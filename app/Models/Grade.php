<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Grade extends Model
{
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
