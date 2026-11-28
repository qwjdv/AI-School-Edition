<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class EnrollmentTransfer extends Model
{
    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw ValidationException::withMessages(['transfer' => 'لا يمكن حذف سجل انتقال دراسي؛ يجب الحفاظ على تاريخ الشعب.']);
        });

        static::creating(function (self $transfer): void {
            $enrollment = Enrollment::query()->findOrFail($transfer->enrollment_id);
            $transfer->branch_id = $enrollment->branch_id;
            $transfer->academic_year_id = $enrollment->academic_year_id;
        });
    }

    protected $fillable = [
        'enrollment_id',
        'from_section_id',
        'to_section_id',
        'transferred_by',
        'transfer_date',
        'reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'transfer_date' => 'date',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function fromSection(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'from_section_id');
    }

    public function toSection(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'to_section_id');
    }

    public function transferredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transferred_by');
    }
}
