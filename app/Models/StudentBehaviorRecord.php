<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class StudentBehaviorRecord extends Model
{
    protected static function booted(): void
    {
        static::saving(function (self $record): void {
            if (!$record->enrollment_id) {
                return;
            }

            $enrollment = Enrollment::with('academicYear')->findOrFail($record->enrollment_id);
            $observedAt = Carbon::parse($record->observed_at);

            if ((int) $record->student_id !== (int) $enrollment->student_id) {
                throw ValidationException::withMessages([
                    'enrollment_id' => 'التسجيل الدراسي لا يتبع الطالب المحدد في سجل السلوك.',
                ]);
            }

            if ($enrollment->enrollment_date && $observedAt->toDateString() < $enrollment->enrollment_date->toDateString()) {
                throw ValidationException::withMessages([
                    'observed_at' => 'لا يمكن تسجيل ملاحظة سلوكية بتاريخ يسبق تسجيل الطالب.',
                ]);
            }

            $year = $enrollment->academicYear;
            if ($year && ($observedAt->toDateString() < $year->start_date->toDateString()
                || $observedAt->toDateString() > $year->end_date->toDateString())) {
                throw ValidationException::withMessages([
                    'observed_at' => 'تاريخ الملاحظة السلوكية يجب أن يقع داخل السنة الدراسية للتسجيل.',
                ]);
            }
        });
    }

    protected $fillable = [
        'student_id',
        'enrollment_id',
        'recorded_by',
        'category',
        'severity',
        'title',
        'description',
        'action_taken',
        'observed_at',
    ];

    protected function casts(): array
    {
        return ['observed_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
