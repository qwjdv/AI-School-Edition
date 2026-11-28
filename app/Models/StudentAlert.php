<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class StudentAlert extends Model
{
    protected static function booted(): void
    {
        static::saving(function (self $alert): void {
            $student = Student::query()->findOrFail($alert->student_id);
            $enrollment = $alert->enrollment_id
                ? Enrollment::query()->findOrFail($alert->enrollment_id)
                : null;
            $assessment = $alert->risk_assessment_id
                ? StudentRiskAssessment::query()->findOrFail($alert->risk_assessment_id)
                : null;

            if ($enrollment && (int) $enrollment->student_id !== (int) $student->id) {
                throw ValidationException::withMessages([
                    'enrollment_id' => 'التسجيل الدراسي لا يعود إلى الطالب المرتبط بالتنبيه.',
                ]);
            }

            if ($assessment && (int) $assessment->student_id !== (int) $student->id) {
                throw ValidationException::withMessages([
                    'risk_assessment_id' => 'تقييم المخاطر لا يعود إلى الطالب المرتبط بالتنبيه.',
                ]);
            }

            if ($enrollment && $assessment && (int) $assessment->enrollment_id !== (int) $enrollment->id) {
                throw ValidationException::withMessages([
                    'risk_assessment_id' => 'تقييم المخاطر لا يتبع التسجيل الدراسي المرتبط بالتنبيه.',
                ]);
            }

            if (!$enrollment && $assessment && $alert->enrollment_id !== null) {
                throw ValidationException::withMessages([
                    'enrollment_id' => 'التسجيل الدراسي المرتبط بالتنبيه غير صالح.',
                ]);
            }
        });
    }

    protected $fillable = [
        'student_id',
        'enrollment_id',
        'risk_assessment_id',
        'recipient_user_id',
        'assigned_to',
        'category',
        'severity',
        'title',
        'message',
        'status',
        'dedupe_key',
        'context',
        'detected_at',
        'read_at',
        'acknowledged_at',
        'resolved_at',
        'acknowledged_by',
        'resolved_by',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'detected_at' => 'datetime',
            'read_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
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

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function interventions(): HasMany
    {
        return $this->hasMany(StudentIntervention::class, 'alert_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(StudentAlertEvent::class, 'alert_id')->orderBy('occurred_at');
    }
}
