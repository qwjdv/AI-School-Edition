<?php

namespace App\Services;

use App\Models\StudentAlert;
use App\Models\StudentAlertEvent;
use App\Models\Student;
use App\Models\StudentIntervention;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class StudentInterventionService
{
    /**
     * Create a planned follow-up action linked to the student's case.
     * Authorization and institution/branch scoping must be enforced by the caller.
     */
    public function create(array $data, int $actorUserId): StudentIntervention
    {
        $validated = Validator::make($data, [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'enrollment_id' => ['nullable', 'integer', 'exists:enrollments,id'],
            'risk_assessment_id' => ['nullable', 'integer', 'exists:student_risk_assessments,id'],
            'alert_id' => ['nullable', 'integer', 'exists:student_alerts,id'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'intervention_type' => ['required', 'in:parent_contact,academic_support,attendance_follow_up,counseling,teacher_meeting,other'],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'planned_at' => ['nullable', 'date'],
            'due_at' => ['nullable', 'date', 'after_or_equal:planned_at'],
            'next_review_at' => ['nullable', 'date'],
        ])->validate();

        $student = Student::query()->findOrFail($validated['student_id']);
        $enrollment = null;
        $assessment = null;
        $alert = null;

        if (!empty($validated['assigned_to'])) {
            app(StudentStaffAssignmentService::class)->findAssignableUser(
                $student,
                (int) $validated['assigned_to'],
                'risk.view'
            );
        }

        if (!empty($validated['enrollment_id'])) {
            $enrollment = \App\Models\Enrollment::findOrFail($validated['enrollment_id']);
            if ((int) $enrollment->student_id !== (int) $validated['student_id']) {
                throw ValidationException::withMessages([
                    'enrollment_id' => 'التسجيل الدراسي لا يعود إلى الطالب المحدد.',
                ]);
            }
        }

        if (!empty($validated['risk_assessment_id'])) {
            $assessment = \App\Models\StudentRiskAssessment::findOrFail($validated['risk_assessment_id']);
            if ((int) $assessment->student_id !== (int) $validated['student_id']) {
                throw ValidationException::withMessages([
                    'risk_assessment_id' => 'تقييم المخاطر لا يعود إلى الطالب المحدد.',
                ]);
            }
        }

        if (!empty($validated['alert_id'])) {
            $alert = StudentAlert::findOrFail($validated['alert_id']);
            if ((int) $alert->student_id !== (int) $validated['student_id']) {
                throw ValidationException::withMessages([
                    'alert_id' => 'التنبيه لا يعود إلى الطالب المحدد.',
                ]);
            }
            if ($alert->risk_assessment_id !== null) {
                $alertAssessmentId = (int) $alert->risk_assessment_id;
                if ($assessment !== null && (int) $assessment->id !== $alertAssessmentId) {
                    throw ValidationException::withMessages([
                        'alert_id' => 'التنبيه مرتبط بتقييم مخاطر مختلف.',
                    ]);
                }
                $assessment ??= \App\Models\StudentRiskAssessment::findOrFail($alertAssessmentId);
                $validated['risk_assessment_id'] = $assessment->id;
            }
        }

        $linkedEnrollmentIds = array_values(array_filter([
            $enrollment?->id,
            $assessment?->enrollment_id,
            $alert?->enrollment_id,
        ]));
        if (count(array_unique(array_map('intval', $linkedEnrollmentIds))) > 1) {
            throw ValidationException::withMessages([
                'enrollment_id' => 'التسجيلات المرتبطة بالطالب والتقييم والتنبيه غير متطابقة.',
            ]);
        }

        $linkedEnrollmentId = $linkedEnrollmentIds[0] ?? null;
        if ($linkedEnrollmentId !== null) {
            $enrollment ??= \App\Models\Enrollment::findOrFail($linkedEnrollmentId);
            if ((int) $enrollment->student_id !== (int) $validated['student_id']) {
                throw ValidationException::withMessages([
                    'enrollment_id' => 'التسجيل الدراسي المرتبط لا يعود إلى الطالب المحدد.',
                ]);
            }
            $validated['enrollment_id'] = $enrollment->id;
        }

        return DB::transaction(function () use ($validated, $actorUserId) {
            $intervention = StudentIntervention::create(array_merge($validated, [
                'created_by' => $actorUserId,
                'status' => 'planned',
                'effectiveness' => 'unknown',
            ]));
            $this->recordAudit($intervention, $actorUserId, 'student_intervention.created',
                [], ['status' => 'planned', 'intervention_type' => $intervention->intervention_type]);

            return $intervention;
        });
    }

    /**
     * Start a planned intervention and update its linked alert lifecycle.
     */
    public function start(StudentIntervention $intervention, int $actorUserId): StudentIntervention
    {
        return DB::transaction(function () use ($intervention, $actorUserId) {
            $intervention = StudentIntervention::lockForUpdate()->findOrFail($intervention->id);
            if (!in_array($intervention->status, ['planned', 'in_progress'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'لا يمكن بدء تدخل مكتمل أو ملغى.',
                ]);
            }

            if ($intervention->status === 'planned') {
                $intervention->update([
                    'status' => 'in_progress',
                    'started_at' => now(),
                ]);
                $this->recordAudit($intervention, $actorUserId, 'student_intervention.started',
                    ['status' => 'planned'], ['status' => 'in_progress']);
            }

            if ($intervention->alert_id) {
                $alert = StudentAlert::lockForUpdate()->findOrFail($intervention->alert_id);
                if (in_array($alert->status, ['new', 'acknowledged'], true)) {
                    $oldStatus = $alert->status;
                    $alert->update(['status' => 'in_progress']);

                    StudentAlertEvent::create([
                        'alert_id' => $alert->id,
                        'actor_user_id' => $actorUserId,
                        'event_type' => 'status_changed',
                        'from_status' => $oldStatus,
                        'to_status' => 'in_progress',
                        'note' => 'بدأ تنفيذ خطة التدخل الطلابي.',
                        'metadata' => ['intervention_id' => $intervention->id],
                        'occurred_at' => now(),
                    ]);
                    $this->recordAlertAudit($alert, $actorUserId, 'student_alert.intervention_started',
                        ['status' => $oldStatus], ['status' => 'in_progress', 'intervention_id' => $intervention->id]);
                }
            }

            return $intervention->refresh();
        });
    }

    /**
     * Complete an intervention and record its observed outcome.
     */
    public function complete(
        StudentIntervention $intervention,
        string $outcome,
        string $effectiveness,
        int $actorUserId
    ): StudentIntervention {
        $validated = Validator::make([
            'outcome' => $outcome,
            'effectiveness' => $effectiveness,
        ], [
            'outcome' => ['required', 'string', 'max:5000'],
            'effectiveness' => ['required', 'in:ineffective,partially_effective,effective'],
        ])->validate();

        return DB::transaction(function () use ($intervention, $validated, $actorUserId) {
            $intervention = StudentIntervention::lockForUpdate()->findOrFail($intervention->id);
            if ($intervention->status !== 'in_progress') {
                throw ValidationException::withMessages([
                    'status' => 'يجب بدء تنفيذ التدخل قبل تسجيل اكتماله.',
                ]);
            }

            $oldStatus = $intervention->status;
            $intervention->update([
                'status' => 'completed',
                'completed_at' => now(),
                'outcome' => $validated['outcome'],
                'effectiveness' => $validated['effectiveness'],
            ]);

            $this->recordAudit($intervention, $actorUserId, 'student_intervention.completed',
                ['status' => $oldStatus], ['status' => 'completed', 'effectiveness' => $validated['effectiveness']]);

            if ($intervention->alert_id) {
                $alert = StudentAlert::query()->lockForUpdate()->findOrFail($intervention->alert_id);

                StudentAlertEvent::create([
                    'alert_id' => $alert->id,
                    'actor_user_id' => $actorUserId,
                    'event_type' => 'comment_added',
                    'from_status' => $alert->status,
                    'to_status' => $alert->status,
                    'note' => 'اكتمل التدخل الطلابي: '.$intervention->title.'. النتيجة: '.$validated['outcome'],
                    'metadata' => [
                        'intervention_id' => $intervention->id,
                        'effectiveness' => $validated['effectiveness'],
                    ],
                    'occurred_at' => now(),
                ]);

                $this->recordAlertAudit($alert, $actorUserId, 'student_alert.intervention_completed',
                    ['status' => $alert->status],
                    [
                        'status' => $alert->status,
                        'intervention_id' => $intervention->id,
                        'effectiveness' => $validated['effectiveness'],
                    ]);
            }

            return $intervention->refresh();
        });
    }

    public function cancel(StudentIntervention $intervention, int $actorUserId): StudentIntervention
    {
        return DB::transaction(function () use ($intervention, $actorUserId) {
            $intervention = StudentIntervention::query()->lockForUpdate()->findOrFail($intervention->id);
            if (!in_array($intervention->status, ['planned', 'in_progress'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'لا يمكن إلغاء تدخل مكتمل أو ملغى مسبقاً.',
                ]);
            }

            $oldStatus = $intervention->status;
            $intervention->update(['status' => 'cancelled']);
            $this->recordAudit($intervention, $actorUserId, 'student_intervention.cancelled',
                ['status' => $oldStatus], ['status' => 'cancelled']);

            if ($intervention->alert_id) {
                $alert = StudentAlert::query()->lockForUpdate()->findOrFail($intervention->alert_id);
                $hasOtherActiveInterventions = StudentIntervention::query()
                    ->where('alert_id', $alert->id)
                    ->whereKeyNot($intervention->id)
                    ->whereIn('status', ['planned', 'in_progress'])
                    ->exists();

                if ($alert->status === 'in_progress' && !$hasOtherActiveInterventions) {
                    $alert->update(['status' => 'acknowledged']);
                    StudentAlertEvent::create([
                        'alert_id' => $alert->id,
                        'actor_user_id' => $actorUserId,
                        'event_type' => 'status_changed',
                        'from_status' => 'in_progress',
                        'to_status' => 'acknowledged',
                        'note' => 'أُلغي التدخل؛ أعيد التنبيه إلى قائمة المتابعة لاستكمال المعالجة.',
                        'metadata' => ['intervention_id' => $intervention->id],
                        'occurred_at' => now(),
                    ]);
                    $this->recordAlertAudit($alert, $actorUserId, 'student_alert.intervention_cancelled',
                        ['status' => 'in_progress'], ['status' => 'acknowledged', 'intervention_id' => $intervention->id]);
                }
            }

            return $intervention->refresh();
        });
    }

    private function recordAlertAudit(
        StudentAlert $alert,
        int $actorUserId,
        string $event,
        array $oldValues,
        array $newValues
    ): void {
        $student = $alert->student()->firstOrFail();
        app(AuditLogService::class)->record(
            $alert,
            $event,
            User::query()->findOrFail($actorUserId),
            $oldValues,
            $newValues,
            $student->institution_id === null ? null : (int) $student->institution_id,
            $student->branch_id === null ? null : (int) $student->branch_id,
        );
    }

    private function recordAudit(
        StudentIntervention $intervention,
        int $actorUserId,
        string $event,
        array $oldValues,
        array $newValues
    ): void {
        $student = $intervention->student()->firstOrFail();
        app(AuditLogService::class)->record(
            $intervention,
            $event,
            User::query()->findOrFail($actorUserId),
            $oldValues,
            $newValues,
            $student->institution_id === null ? null : (int) $student->institution_id,
            $student->branch_id === null ? null : (int) $student->branch_id,
        );
    }
}
