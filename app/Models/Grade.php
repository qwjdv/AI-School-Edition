<?php

namespace App\Models;

use App\Models\EnrollmentTransfer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Grade extends Model
{
    protected static function booted(): void
    {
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

            $sectionIsCurrent = (int) $exam->section_id === (int) $enrollment->section_id;
            $sectionIsHistorical = EnrollmentTransfer::query()
                ->where('enrollment_id', $enrollment->id)
                ->where(fn ($query) => $query
                    ->where('from_section_id', $exam->section_id)
                    ->orWhere('to_section_id', $exam->section_id))
                ->exists();

            if (!$sectionIsCurrent && !$sectionIsHistorical) {
                throw ValidationException::withMessages([
                    'exam_id' => 'لا يمكن تسجيل درجة في شعبة لم يكن الطالب مسجلاً فيها حالياً أو وفق سجل النقل.',
                ]);
            }

            if (($grade->status ?? 'graded') === 'graded'
                && ((float) $grade->marks_obtained < 0
                    || (float) $grade->marks_obtained > (float) $exam->total_marks)) {
                throw ValidationException::withMessages([
                    'marks_obtained' => 'يجب أن تكون الدرجة بين صفر والدرجة النهائية للاختبار.',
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
