<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class StudentAlertEvent extends Model
{
    protected static function booted(): void
    {
        static::updating(function (): void {
            throw ValidationException::withMessages([
                'event' => 'لا يمكن تعديل حدث محفوظ في سجل التنبيه؛ أضف حدثاً جديداً لتوثيق التغيير.',
            ]);
        });

        static::deleting(function (): void {
            throw ValidationException::withMessages([
                'event' => 'لا يمكن حذف حدث من سجل التنبيه؛ يجب الحفاظ على التسلسل التاريخي.',
            ]);
        });
    }

    protected $fillable = [
        'alert_id',
        'actor_user_id',
        'event_type',
        'from_status',
        'to_status',
        'note',
        'metadata',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(StudentAlert::class, 'alert_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
