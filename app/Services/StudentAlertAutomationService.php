<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\StudentAlert;
use App\Models\StudentAlertEvent;
use App\Models\StudentRiskAssessment;
use App\Notifications\StudentAlertNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class StudentAlertAutomationService
{
    /**
     * Create one traceable inbox alert for a meaningful risk assessment.
     * Reassessments update an existing open alert instead of spamming duplicates.
     */
    public function createFromAssessment(StudentRiskAssessment $assessment): ?StudentAlert
    {
        if ($assessment->risk_level === 'insufficient_data') {
            return $this->createDataQualityAlert($assessment);
        }

        // Close only the data-quality case once academic evidence becomes available.
        // Risk alerts remain open for a staff member to review and resolve.
        $this->resolveOpenDataQualityAlert($assessment);

        if ($assessment->risk_level === 'low') {
            return $this->refreshOpenAlertForLowRisk($assessment);
        }

        if (!in_array($assessment->risk_level, ['moderate', 'high', 'critical'], true)) {
            return null;
        }

        return DB::transaction(function () use ($assessment) {
            Enrollment::query()
                ->whereKey($assessment->enrollment_id)
                ->lockForUpdate()
                ->firstOrFail();

            $severity = match ($assessment->risk_level) {
                'critical' => 'critical',
                'high' => 'urgent',
                default => 'warning',
            };

            $recommendations = $assessment->recommended_actions ?? [];
            $message = $assessment->explanation;
            if ($recommendations !== []) {
                $message .= "\n\nالتوصيات الأولية:\n- " . implode("\n- ", $recommendations);
            }

            $context = [
                'risk_level' => $assessment->risk_level,
                'risk_score' => $assessment->risk_score,
                'model_version' => $assessment->model_version,
                'period_start' => $assessment->period_start?->toDateString(),
                'period_end' => $assessment->period_end?->toDateString(),
            ];

            $alert = StudentAlert::query()
                ->where('enrollment_id', $assessment->enrollment_id)
                ->where('category', 'general_risk')
                ->whereIn('status', ['new', 'acknowledged', 'in_progress'])
                ->orderByDesc('detected_at')
                ->lockForUpdate()
                ->first();

            if ($alert) {
                $previousSeverity = $alert->severity;
                $alert->update([
                    'risk_assessment_id' => $assessment->getKey(),
                    'severity' => $severity,
                    'title' => 'تنبيه تعثر دراسي: ' . $this->riskLabel($assessment->risk_level),
                    'message' => $message,
                    'context' => $context,
                    'detected_at' => $assessment->assessed_at ?? now(),
                ]);

                StudentAlertEvent::create([
                    'alert_id' => $alert->id,
                    'actor_user_id' => null,
                    'event_type' => 'comment_added',
                    'from_status' => $alert->status,
                    'to_status' => $alert->status,
                    'note' => 'تم تحديث بيانات التنبيه بعد إعادة تقييم مخاطر الطالب؛ بقي التنبيه مفتوحاً دون إنشاء تنبيه مكرر.',
                    'metadata' => [
                        'source' => 'risk_reassessment',
                        'risk_assessment_id' => $assessment->id,
                        'risk_level' => $assessment->risk_level,
                        'risk_score' => $assessment->risk_score,
                        'model_version' => $assessment->model_version,
                    ],
                    'occurred_at' => $assessment->assessed_at ?? now(),
                ]);

                if ($this->isSeverityEscalation($previousSeverity, $severity)) {
                    $this->notifyGuardiansAfterCommit($alert);
                }

                return $alert->refresh();
            }

            $alert = StudentAlert::create([
                'student_id' => $assessment->student_id,
                'enrollment_id' => $assessment->enrollment_id,
                'risk_assessment_id' => $assessment->getKey(),
                'category' => 'general_risk',
                'severity' => $severity,
                'title' => 'تنبيه تعثر دراسي: ' . $this->riskLabel($assessment->risk_level),
                'message' => $message,
                'status' => 'new',
                'dedupe_key' => 'risk-assessment:' . $assessment->getKey(),
                'context' => $context,
                'detected_at' => $assessment->assessed_at ?? now(),
            ]);

            StudentAlertEvent::create([
                'alert_id' => $alert->id,
                'actor_user_id' => null,
                'event_type' => 'created',
                'from_status' => null,
                'to_status' => 'new',
                'note' => 'تم إنشاء التنبيه آلياً بناءً على تقييم مخاطر دراسية.',
                'metadata' => [
                    'source' => 'risk_assessment',
                    'risk_assessment_id' => $assessment->id,
                    'model_version' => $assessment->model_version,
                ],
                'occurred_at' => $assessment->assessed_at ?? now(),
            ]);

            $this->notifyGuardiansAfterCommit($alert);

            return $alert;
        });
    }

    /**
     * Resolve a missing-data alert when a later assessment has sufficient evidence.
     */
    private function resolveOpenDataQualityAlert(StudentRiskAssessment $assessment): void
    {
        DB::transaction(function () use ($assessment) {
            Enrollment::query()
                ->whereKey($assessment->enrollment_id)
                ->lockForUpdate()
                ->firstOrFail();

            $alert = StudentAlert::query()
                ->where('enrollment_id', $assessment->enrollment_id)
                ->where('category', 'missing_assessment')
                ->whereIn('status', ['new', 'acknowledged', 'in_progress'])
                ->orderByDesc('detected_at')
                ->lockForUpdate()
                ->first();

            if (!$alert) {
                return;
            }

            $previousStatus = $alert->status;
            $alert->update([
                'status' => 'resolved',
                'resolved_at' => $assessment->assessed_at ?? now(),
                'resolved_by' => null,
            ]);

            StudentAlertEvent::create([
                'alert_id' => $alert->id,
                'actor_user_id' => null,
                'event_type' => 'status_changed',
                'from_status' => $previousStatus,
                'to_status' => 'resolved',
                'note' => 'أصبحت بيانات الطالب كافية لإجراء تقييم المخاطر؛ أُغلق تنبيه نقص البيانات آلياً.',
                'metadata' => [
                    'source' => 'data_quality_restored',
                    'risk_assessment_id' => $assessment->id,
                    'risk_level' => $assessment->risk_level,
                ],
                'occurred_at' => $assessment->assessed_at ?? now(),
            ]);
        });
    }

    /**
     * Reflect improvement in an existing alert without silently closing it.
     * A staff member must review and resolve the case.
     */
    private function refreshOpenAlertForLowRisk(StudentRiskAssessment $assessment): ?StudentAlert
    {
        return DB::transaction(function () use ($assessment) {
            Enrollment::query()
                ->whereKey($assessment->enrollment_id)
                ->lockForUpdate()
                ->firstOrFail();

            $alert = StudentAlert::query()
                ->where('enrollment_id', $assessment->enrollment_id)
                ->where('category', 'general_risk')
                ->whereIn('status', ['new', 'acknowledged', 'in_progress'])
                ->orderByDesc('detected_at')
                ->lockForUpdate()
                ->first();

            if (!$alert) {
                return null;
            }

            $previousSeverity = $alert->severity;
            $previousRiskLevel = $alert->context['risk_level'] ?? null;
            $context = array_merge($alert->context ?? [], [
                'risk_level' => 'low',
                'risk_score' => $assessment->risk_score,
                'model_version' => $assessment->model_version,
                'period_start' => $assessment->period_start?->toDateString(),
                'period_end' => $assessment->period_end?->toDateString(),
                'requires_staff_review' => true,
            ]);

            $alert->update([
                'risk_assessment_id' => $assessment->getKey(),
                'severity' => 'info',
                'title' => 'تحسن مؤشر التعثر الدراسي',
                'message' => ($assessment->explanation ?? 'أظهر التقييم الحالي مستوى مخاطر منخفضاً.')
                    . "\n\nتم رصد تحسن في المؤشر. يرجى مراجعة الحالة من قبل الموظف المختص وإغلاق التنبيه عند التأكد من استقرار الطالب.",
                'context' => $context,
                'detected_at' => $assessment->assessed_at ?? now(),
            ]);

            if ($previousSeverity !== 'info' || $previousRiskLevel !== 'low') {
                StudentAlertEvent::create([
                    'alert_id' => $alert->id,
                    'actor_user_id' => null,
                    'event_type' => 'comment_added',
                    'from_status' => $alert->status,
                    'to_status' => $alert->status,
                    'note' => 'انخفض تقييم المخاطر إلى مستوى منخفض. تم تحديث شدة التنبيه إلى معلوماتية مع إبقاء الحالة مفتوحة لمراجعة الموظف.',
                    'metadata' => [
                        'source' => 'risk_improvement',
                        'risk_assessment_id' => $assessment->id,
                        'risk_score' => $assessment->risk_score,
                        'previous_severity' => $previousSeverity,
                    ],
                    'occurred_at' => $assessment->assessed_at ?? now(),
                ]);

                // Send one update when the open case improves; do not notify on every low-risk run.
                $this->notifyGuardiansAfterCommit($alert);
            }

            return $alert->refresh();
        });
    }

    /**
     * Notify only guardians explicitly permitted to receive student notifications.
     * Delivery is deferred until the surrounding database transaction commits.
     */
    private function notifyGuardiansAfterCommit(StudentAlert $alert): void
    {
        $alertId = $alert->getKey();

        DB::afterCommit(function () use ($alertId): void {
            $currentAlert = StudentAlert::query()
                ->with('student.guardians.user')
                ->find($alertId);

            if (!$currentAlert) {
                return;
            }

            $recipients = $currentAlert->student->guardians
                ->filter(fn ($guardian) => (bool) $guardian->pivot->can_receive_notifications)
                ->pluck('user')
                ->filter()
                ->unique('id')
                ->values();

            if ($recipients->isNotEmpty()) {
                Notification::send(
                    $recipients,
                    new StudentAlertNotification($currentAlert, 'guardian')
                );
            }
        });
    }

    private function isSeverityEscalation(string $previous, string $current): bool
    {
        $rank = ['info' => 0, 'warning' => 1, 'urgent' => 2, 'critical' => 3];

        return ($rank[$current] ?? 0) > ($rank[$previous] ?? 0);
    }

    /**
     * Missing evidence is a data-quality issue, never a low-risk result.
     * Keep one open follow-up per enrollment and record every reassessment.
     */
    private function createDataQualityAlert(StudentRiskAssessment $assessment): StudentAlert
    {
        return DB::transaction(function () use ($assessment) {
            Enrollment::query()
                ->whereKey($assessment->enrollment_id)
                ->lockForUpdate()
                ->firstOrFail();

            $alert = StudentAlert::query()
                ->where('enrollment_id', $assessment->enrollment_id)
                ->where('category', 'missing_assessment')
                ->whereIn('status', ['new', 'acknowledged', 'in_progress'])
                ->orderByDesc('detected_at')
                ->lockForUpdate()
                ->first();

            $attributes = [
                'risk_assessment_id' => $assessment->getKey(),
                'severity' => 'warning',
                'title' => 'بيانات الطالب غير مكتملة',
                'message' => 'لا توجد سجلات حضور أو درجات كافية لإجراء تقييم موثوق. يرجى استكمال البيانات قبل تصنيف مستوى المخاطر.',
                'context' => [
                    'issue' => 'insufficient_evidence',
                    'risk_score' => $assessment->risk_score,
                    'model_version' => $assessment->model_version,
                    'period_start' => $assessment->period_start?->toDateString(),
                    'period_end' => $assessment->period_end?->toDateString(),
                ],
                'detected_at' => $assessment->assessed_at ?? now(),
            ];

            if ($alert) {
                $alert->update($attributes);
                StudentAlertEvent::create([
                    'alert_id' => $alert->id,
                    'actor_user_id' => null,
                    'event_type' => 'comment_added',
                    'from_status' => $alert->status,
                    'to_status' => $alert->status,
                    'note' => 'أعاد النظام فحص البيانات وما زالت الأدلة غير كافية لإصدار تقييم مخاطر.',
                    'metadata' => [
                        'source' => 'data_quality_reassessment',
                        'risk_assessment_id' => $assessment->id,
                    ],
                    'occurred_at' => $assessment->assessed_at ?? now(),
                ]);

                return $alert->refresh();
            }

            $alert = StudentAlert::create(array_merge($attributes, [
                'student_id' => $assessment->student_id,
                'enrollment_id' => $assessment->enrollment_id,
                'category' => 'missing_assessment',
                'status' => 'new',
                'dedupe_key' => 'insufficient-data:' . $assessment->getKey(),
            ]));

            StudentAlertEvent::create([
                'alert_id' => $alert->id,
                'actor_user_id' => null,
                'event_type' => 'created',
                'from_status' => null,
                'to_status' => 'new',
                'note' => 'أنشئ تنبيه جودة بيانات لأن سجلات الحضور والدرجات غير متوفرة.',
                'metadata' => [
                    'source' => 'insufficient_evidence',
                    'risk_assessment_id' => $assessment->id,
                ],
                'occurred_at' => $assessment->assessed_at ?? now(),
            ]);

            $this->notifyGuardiansAfterCommit($alert);

            return $alert;
        });
    }

    private function riskLabel(string $level): string
    {
        return match ($level) {
            'critical' => 'حرج',
            'high' => 'مرتفع',
            'moderate' => 'متوسط',
            default => 'منخفض',
        };
    }
}
