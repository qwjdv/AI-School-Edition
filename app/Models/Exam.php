<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Exam extends Model
{
    /**
     * Serialize exam changes with grade writes. This prevents a concurrent
     * grade insert from racing an exam-total or identity update.
     */
    public function save(array $options = []): bool
    {
        return DB::transaction(function () use ($options): bool {
            if ($this->exists) {
                self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            }

            return parent::save($options);
        });
    }

    protected static function booted(): void
    {
        static::saving(function (Exam $exam): void {
            $total = (float) $exam->total_marks;
            $passing = (float) $exam->passing_marks;

            if ($total <= 0 || $passing < 0 || $passing > $total) {
                throw ValidationException::withMessages([
                    'total_marks' => 'الدرجة النهائية يجب أن تكون أكبر من صفر، ودرجة النجاح بين صفر والدرجة النهائية.',
                ]);
            }

            app(\App\Services\AcademicIntegrityService::class)->validateExam([
                'id' => $exam->exists ? $exam->getKey() : null,
                'institution_id' => $exam->institution_id,
                'section_id' => $exam->section_id,
                'subject_id' => $exam->subject_id,
                'academic_year_id' => $exam->academic_year_id,
                'term_id' => $exam->term_id,
                'name' => $exam->name,
                'exam_date' => $exam->exam_date,
                'total_marks' => $exam->total_marks,
                'passing_marks' => $exam->passing_marks,
            ]);
        });
    }

    protected $fillable = [
        'institution_id',
        'section_id',
        'subject_id',
        'academic_year_id',
        'term_id',
        'name',
        'exam_type',
        'exam_date',
        'total_marks',
        'passing_marks',
        'status',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'exam_date' => 'date',
            'total_marks' => 'decimal:2',
            'passing_marks' => 'decimal:2',
        ];
    }

    // المؤسسة التعليمية
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    // الشعبة الدراسية
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    // المادة الدراسية
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    // السنة الدراسية
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    // الفصل الدراسي
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    // درجات الطلاب
    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class);
    }

    // المستخدم الذي أنشأ الاختبار
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
