<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

    public function save(array $options = []): bool
    {
        return DB::transaction(function () use ($options) {
            if ($this->exists) {
                self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            }

            return parent::save($options);
        });
    }

    protected static function booted(): void
    {
        static::saving(function (self $section): void {
            if ($section->isDirty('capacity') && ($section->capacity === null || (int) $section->capacity < 1)) {
                throw ValidationException::withMessages([
                    'capacity' => 'السعة الاستيعابية للشعبة يجب أن تكون أكبر من صفر.',
                ]);
            }

            if ($section->exists && $section->isDirty('capacity')) {
                $activeEnrollments = Enrollment::query()
                    ->where('section_id', $section->getKey())
                    ->where('academic_year_id', $section->academic_year_id)
                    ->where('status', 'active')
                    ->count();

                if ((int) $section->capacity < $activeEnrollments) {
                    throw ValidationException::withMessages([
                        'capacity' => 'لا يمكن خفض سعة الشعبة إلى أقل من عدد التسجيلات النشطة الحالية.',
                    ]);
                }
            }
        });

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
