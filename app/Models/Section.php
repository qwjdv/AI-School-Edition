<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Section extends Model
{
    protected $fillable = [
        'branch_id',
        'class_id',
        'academic_year_id',
        'name',
        'capacity',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $section): void {
            $section->institution_id = Branch::query()
                ->whereKey($section->branch_id)
                ->value('institution_id');
        });
    }

    // الفرع
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    // الصف الدراسي
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    // السنة الدراسية
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    // تسجيلات الطلاب
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    // تكليفات التدريس
    public function teachingAssignments(): HasMany
    {
        return $this->hasMany(TeachingAssignment::class, 'section_id');
    }

    // اختبارات الشعبة
    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class, 'section_id');
    }

    public function timetableEntries(): HasMany
    {
        return $this->hasMany(TimetableEntry::class);
    }
}
