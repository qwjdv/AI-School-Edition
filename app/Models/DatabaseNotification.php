<?php

namespace App\\Models;

use Illuminate\\Notifications\\DatabaseNotification as BaseDatabaseNotification;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

class DatabaseNotification extends BaseDatabaseNotification
{
    public function deliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class, 'notification_id');
    }
}
