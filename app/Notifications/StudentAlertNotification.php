<?php

namespace App\Notifications;

use App\Models\StudentAlert;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class StudentAlertNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly StudentAlert $alert,
        private readonly string $audience = 'school'
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => 'student_alert',
            'alert_id' => $this->alert->getKey(),
            'student_id' => $this->alert->student_id,
            'title' => $this->alert->title,
            'message' => $this->alert->message,
            'severity' => $this->alert->severity,
            'status' => $this->alert->status,
            'audience' => $this->audience,
            'detected_at' => $this->alert->detected_at?->toISOString(),
        ];
    }
}
