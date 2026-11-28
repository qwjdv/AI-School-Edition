<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class StudentIntervention extends Model
{
    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw ValidationException::withMessages([
                'intervention' => 'لا يمكن حذف سجل التدخل؛ حدّث حالته إلى ملغى للاحتفاظ بالتاريخ.',
            ]);
        });

        static::saving(function (self $intervention): void {
            $student = Student::query()->findOrFail($intervention->student_id);
            $enrollment = $intervention->enrollment_id
                ? Enrollment::query()->findOrFail($intervention->enrollment_id)
                : null;
            $assessment = $intervention->risk_assessment_id
                ? StudentRiskAssessment::query()->findOrFail($intervention->risk_assessment_id)
                : null;
            $alert = $intervention->alert_id
                ? StudentAlert::query()->findOrFail($intervention->alert_id)
                : null;

            foreach ([
                'enrollment_id' => $enrollment?->student_id,
                'risk_assessment_id' => $assessment?->student_id,
                'alert_id' => $alert?->student_id,
            ] as $field => $linkedStudentId) {
                if ($linkedStudentId !== null && (int) $linkedStudentId !== (int) $student->id) {
                    throw ValidationException::withMessages([
                        $field => 'يجب أن تكون جميع سجلات التدخل مرتبطة بالطالب نفسه.',
                    ]);
                }
            }

            $linkedEnrollmentIds = array_filter([
                $enrollment?->id,
                $assessment?->enrollment_id,
                $alert?->enrollment_id,
            ]);
            if (count(array_unique(array_map('intval', $linkedEnrollmentIds))) > 1) {
                throw ValidationException::withMessages([
                    'enrollment_id' => 'التدخل مرتبط بتسجيلات دراسية مختلفة.',
                ]);
            }

            if ($intervention->due_at && $intervention->planned_at
                && $intervention->due_at < $intervention->planned_at) {
                throw ValidationException::withMessages([
                    'due_at' => 'موعد الاستحقاق لا يمكن أن يسبق الموعد المخطط.',
                ]);
            }

            if (in_array($intervention->status, ['in_progress', 'completed'], true)
                && !$intervention->started_at) {
                throw ValidationException::withMessages([
                    'started_at' => 'يجب تسجيل وقت بدء التدخل قبل وضعه قيد التنفيذ أو إكماله.',
                ]);
            }

            if ($intervention->status === 'completed'
                && (!$intervention->completed_at || !$intervention->outcome)) {
                throw ValidationException::withMessages([
                    'completed_at' => 'التدخل المكتمل يجب أن يحتوي على وقت إكمال ونتيجة.',
                ]);
            }
        });
    }

    protected $fillable = [
        'student_id',
        'enrollment_id',
        'risk_assessment_id',
        'alert_id',
        'assigned_to',
        'created_by',
        'intervention_type',
        'title',
        'description',
        'status',
        'planned_at',
        'due_at',
        'started_at',
        'completed_at',
        'next_review_at',
        'outcome',
        'effectiveness',
    ];

    protected function casts(): array
    {
        return [
            'planned_at' => 'datetime',
            'due_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'next_review_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function riskAssessment(): BelongsTo
    {
        return $this->belongsTo(StudentRiskAssessment::class);
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(StudentAlert::class, 'alert_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
