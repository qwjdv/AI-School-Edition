<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class Grade extends Model
{
    /**
     * Lock both old and new exam/enrollment scopes in a stable order.
     * Transfers and exam edits use the same parent-row locks, so historical
     * section validation and grade bounds cannot race those operations.
     */
    public function save(array $options = []): bool
    {
        return DB::transaction(function () use ($options): bool {
            $examIds = array_values(array_unique(array_filter([
                $this->exists ? $this->getOriginal('exam_id') : null,
                $this->exam_id,
            ])));
            sort($examIds);

            $enrollmentIds = array_values(array_unique(array_filter([
                $this->exists ? $this->getOriginal('enrollment_id') : null,
                $this->enrollment_id,
            ])));
            sort($enrollmentIds);

            if ($examIds !== []) {
                $lockedExams = Exam::query()
                    ->whereIn('id', $examIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($lockedExams->count() !== count($examIds)) {
                    throw new \Illuminate\Database\Eloquent\ModelNotFoundException();
                }
            }

            if ($enrollmentIds !== []) {
                $lockedEnrollments = Enrollment::query()
                    ->whereIn('id', $enrollmentIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($lockedEnrollments->count() !== count($enrollmentIds)) {
                    throw new \Illuminate\Database\Eloquent\ModelNotFoundException();
                }
            }

            return parent::save($options);
        });
    }

    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw ValidationException::withMessages([
                'grade' => 'لا يمكن حذف درجة محفوظة؛ صحح الدرجة بتحديثها مع الاحتفاظ بسجلها.',
            ]);
        });

        static::saving(function (Grade $grade): void {
            $exam = Exam::query()->findOrFail($grade->exam_id);
            $enrollment = Enrollment::query()->findOrFail($grade->enrollment_id);

            $examBranchId = Section::query()
                ->whereKey($exam->section_id)
                ->value('branch_id');

            if ((int) $exam->academic_year_id !== (int) $enrollment->academic_year_id
                || (int) $examBranchId !== (int) $enrollment->branch_id) {
                throw ValidationException::withMessages([
                    'enrollment_id' => 'يجب أن يكون الاختبار في الفرع والسنة الدراسية نفسيهما لتسجيل الطالب.',
                ]);
            }

            if (!$enrollment->wasInSectionOnDate((int) $exam->section_id, $exam->exam_date)) {
                throw ValidationException::withMessages([
                    'exam_id' => 'تاريخ الاختبار لا يقع ضمن فترة تسجيل الطالب في هذه الشعبة.',
                ]);
            }

            if (!is_numeric($grade->marks_obtained)
                || (float) $grade->marks_obtained < 0
                || (float) $grade->marks_obtained > (float) $exam->total_marks) {
                throw ValidationException::withMessages([
                    'marks_obtained' => 'يجب أن تكون الدرجة رقمية وبين صفر والدرجة النهائية للاختبار، مهما كانت حالة الدرجة.',
                ]);
            }

            $grade->section_id = $exam->section_id;
            $grade->academic_year_id = $exam->academic_year_id;
        });
    }

    protected $fillable = [
        'exam_id',
        'enrollment_id',
        'marks_obtained',
        'status',
        'remarks',
        'entered_by',
    ];

    protected function casts(): array
    {
        return [
            'marks_obtained' => 'decimal:2',
        ];
    }

    // الاختبار
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    // التسجيل الدراسي للطالب
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    // المستخدم الذي أدخل الدرجة
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }
}
