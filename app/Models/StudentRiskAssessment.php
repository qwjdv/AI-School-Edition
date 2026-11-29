<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class StudentRiskAssessment extends Model
{
    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw ValidationException::withMessages([
                'assessment' => 'لا يمكن حذف تقييم المخاطر المحفوظ؛ يجب الاحتفاظ بتاريخ التقييم.',
            ]);
        });

        static::saving(function (self $assessment): void {
            $enrollment = Enrollment::query()->findOrFail($assessment->enrollment_id);

            if ((int) $assessment->student_id !== (int) $enrollment->student_id) {
                throw ValidationException::withMessages([
                    'enrollment_id' => 'تقييم المخاطر يجب أن يتبع الطالب المرتبط بالتسجيل الدراسي.',
                ]);
            }

            if (!is_numeric($assessment->risk_score) || $assessment->risk_score < 0 || $assessment->risk_score > 100) {
                throw ValidationException::withMessages([
                    'risk_score' => 'درجة المخاطر يجب أن تكون بين صفر و100.',
                ]);
            }

            if ($assessment->confidence_score !== null
                && (!is_numeric($assessment->confidence_score)
                    || $assessment->confidence_score < 0
                    || $assessment->confidence_score > 100)) {
                throw ValidationException::withMessages([
                    'confidence_score' => 'مؤشر اكتمال البيانات يجب أن يكون بين صفر و100.',
                ]);
            }

            if ($assessment->period_start && $assessment->period_end
                && $assessment->period_start > $assessment->period_end) {
                throw ValidationException::withMessages([
                    'period_end' => 'نهاية فترة التقييم يجب ألا تسبق بدايتها.',
                ]);
            }
        });
    }

    protected $fillable = [
        'student_id',
        'enrollment_id',
        'risk_level',
        'risk_score',
        'confidence_score',
        'period_start',
        'period_end',
        'indicators',
        'explanation',
        'recommended_actions',
        'model_version',
        'assessed_at',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'risk_score' => 'integer',
            'confidence_score' => 'decimal:2',
            'period_start' => 'date',
            'period_end' => 'date',
            'indicators' => 'array',
            'recommended_actions' => 'array',
            'assessed_at' => 'datetime',
            'reviewed_at' => 'datetime',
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

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function interventions(): HasMany
    {
        return $this->hasMany(StudentIntervention::class, 'risk_assessment_id');
    }
}
