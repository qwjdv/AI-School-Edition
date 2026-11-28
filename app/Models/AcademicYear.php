<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicYear extends Model
{
    protected $fillable = [
        'institution_id',
        'name',
        'start_date',
        'end_date',
        'is_current',
        'status',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $year): void {
            app(\App\Services\AcademicIntegrityService::class)->validateAcademicYear([
                'id' => $year->exists ? $year->getKey() : null,
                'institution_id' => $year->institution_id,
                'start_date' => $year->start_date,
                'end_date' => $year->end_date,
            ]);
        });
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_current' => 'boolean',
        ];
    }

    // المؤسسة التعليمية
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    // الفصول الدراسية
    public function terms(): HasMany
    {
        return $this->hasMany(Term::class);
    }

    // الشعب الدراسية
    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }

    // تسجيلات الطلاب
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    // تكليفات التدريس
    public function teachingAssignments(): HasMany
    {
        return $this->hasMany(TeachingAssignment::class, 'academic_year_id');
    }

    // اختبارات السنة الدراسية
    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class, 'academic_year_id');
    }
}
