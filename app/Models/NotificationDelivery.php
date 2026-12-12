<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class NotificationDelivery extends Model
{
    protected $fillable = [
        'notification_id',
        'recipient_user_id',
        'user_device_token_id',
        'provider',
        'status',
        'attempts',
        'provider_message_id',
        'failure_code',
        'failure_message',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $delivery): void {
            if (
                $delivery->recipient_user_id === null
                && ($delivery->notification_id !== null || $delivery->user_device_token_id !== null)
                && (
                    !$delivery->exists
                    || $delivery->isDirty('recipient_user_id')
                    || $delivery->isDirty('notification_id')
                    || $delivery->isDirty('user_device_token_id')
                )
            ) {
                throw ValidationException::withMessages([
                    'recipient_user_id' => 'يجب تحديد المستلم عند إنشاء أو تغيير مراجع سجل التسليم.',
                ]);
            }

            if ($delivery->user_device_token_id !== null) {
                if ($delivery->recipient_user_id === null) {
                    throw ValidationException::withMessages([
                        'recipient_user_id' => 'يجب تحديد مستلم عند إسناد محاولة التسليم إلى جهاز.',
                    ]);
                }

                $device = UserDeviceToken::query()
                    ->find($delivery->user_device_token_id);

                if (!$device || (int) $device->user_id !== (int) $delivery->recipient_user_id) {
                    throw ValidationException::withMessages([
                        'user_device_token_id' => 'جهاز التسليم لا يتبع حساب المستلم المحدد.',
                    ]);
                }
            }

            if ($delivery->notification_id !== null && $delivery->recipient_user_id !== null) {
                $notification = DatabaseNotification::query()
                    ->find($delivery->notification_id);

                if (
                    $notification
                    && (
                        $notification->notifiable_type !== (new User())->getMorphClass()
                        || (string) $notification->notifiable_id !== (string) $delivery->recipient_user_id
                    )
                ) {
                    throw ValidationException::withMessages([
                        'notification_id' => 'الإشعار لا يعود إلى حساب المستلم المحدد.',
                    ]);
                }
            }
        });
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }

    public function deviceToken(): BelongsTo
    {
        return $this->belongsTo(UserDeviceToken::class, 'user_device_token_id');
    }

    public function notification(): BelongsTo
    {
        return $this->belongsTo(DatabaseNotification::class, 'notification_id');
    }
}
