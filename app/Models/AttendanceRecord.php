<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRecord extends Model
{
    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw \\Illuminate\\Validation\\ValidationException::withMessages([
                'attendance' => 'لا يمكن حذف سجل حضور محفوظ؛ صحح الحالة بتحديث السجل.',
            ]);
        });

        static::saving(function (self $record): void {
            app(\App\Services\AcademicIntegrityService::class)->validateAttendanceRecord([
                'enrollment_id' => $record->enrollment_id,
                'attendance_date' => $record->attendance_date,
                'status' => $record->status,
            ]);

            if ($record->check_in && $record->check_out
                && strtotime((string) $record->check_out) < strtotime((string) $record->check_in)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'check_out' => 'وقت الانصراف يجب ألا يسبق وقت الحضور.',
                ]);
            }
        });
    }

    protected $fillable = [
        'enrollment_id',
        'attendance_date',
        'status',
        'check_in',
        'check_out',
        'recorded_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
