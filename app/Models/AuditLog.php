<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Validation\ValidationException;

class AuditLog extends Model
{
    protected static function booted(): void
    {
        static::updating(function (): void {
            throw ValidationException::withMessages([
                'audit_log' => 'لا يمكن تعديل سجل التدقيق بعد حفظه.',
            ]);
        });

        static::deleting(function (): void {
            throw ValidationException::withMessages([
                'audit_log' => 'لا يمكن حذف سجل التدقيق بعد حفظه.',
            ]);
        });
    }

    public $timestamps = false;

    protected $fillable = [
        'institution_id',
        'branch_id',
        'actor_user_id',
        'event',
        'auditable_type',
        'auditable_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
