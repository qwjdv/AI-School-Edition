<?php

namespace App\Services;

use App\Models\StudentAlert;
use App\Models\StudentAlertEvent;
use App\Models\StudentRiskAssessment;

class StudentAlertAutomationService
{
    /**
     * Create one traceable inbox alert for a meaningful risk assessment.
     * Recipient assignment is intentionally left to authorized school staff.
     */
    public function createFromAssessment(StudentRiskAssessment $assessment): ?StudentAlert
    {
        if (!in_array($assessment->risk_level, ['moderate', 'high', 'critical'], true)) {
            return null;
        }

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

        $dedupeKey = 'risk-assessment:' . $assessment->getKey();

        $alert = StudentAlert::firstOrCreate(
            ['dedupe_key' => $dedupeKey],
            [
                'student_id' => $assessment->student_id,
                'enrollment_id' => $assessment->enrollment_id,
                'risk_assessment_id' => $assessment->getKey(),
                'category' => 'general_risk',
                'severity' => $severity,
                'title' => 'تنبيه تعثر دراسي: ' . $this->riskLabel($assessment->risk_level),
                'message' => $message,
                'status' => 'new',
                'context' => [
                    'risk_level' => $assessment->risk_level,
                    'risk_score' => $assessment->risk_score,
                    'model_version' => $assessment->model_version,
                    'period_start' => $assessment->period_start?->toDateString(),
                    'period_end' => $assessment->period_end?->toDateString(),
                ],
                'detected_at' => $assessment->assessed_at ?? now(),
            ]
        );

        if ($alert->wasRecentlyCreated) {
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
        }

        return $alert;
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
