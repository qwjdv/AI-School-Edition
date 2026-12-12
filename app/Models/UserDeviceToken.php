<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class UserDeviceToken extends Model
{
    protected $fillable = [
        'user_id',
        'platform',
        'token',
        'device_name',
        'last_seen_at',
        'revoked_at',
    ];

    protected $hidden = [
        'token',
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $device): void {
            if ($device->exists && $device->isDirty('user_id')) {
                throw ValidationException::withMessages([
                    'user_id' => 'لا يمكن نقل تسجيل الجهاز إلى حساب مستخدم آخر.',
                ]);
            }

            $token = $device->token;

            if (!is_string($token) || trim($token) === '') {
                throw ValidationException::withMessages([
                    'token' => 'رمز الجهاز مطلوب.',
                ]);
            }

            // Always derive the digest on the server; never trust a client-supplied hash.
            $device->token_hash = hash('sha256', $token);
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class, 'user_device_token_id');
    }

    public function scopeActive($query)
    {
        return $query->whereNull('revoked_at');
    }
}
