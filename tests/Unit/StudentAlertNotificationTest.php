<?php

namespace Tests\\Unit;

use App\\Models\\StudentAlert;
use App\\Notifications\\StudentAlertNotification;
use Carbon\\Carbon;
use PHPUnit\\Framework\\TestCase;

class StudentAlertNotificationTest extends TestCase
{
    public function test_it_builds_a_database_notification_with_the_alert_context(): void
    {
        $alert = new StudentAlert([
            'student_id' => 24,
            'title' => 'تنبيه تعثر دراسي',
            'message' => 'تراجع ملحوظ في الأداء.',
            'severity' => 'urgent',
            'status' => 'new',
            'detected_at' => Carbon::parse('2026-11-26 08:00:00'),
        ]);
        $alert->setAttribute('id', 91);

        $notification = new StudentAlertNotification($alert, 'guardian');

        self::assertSame(['database'], $notification->via(new \\stdClass()));

        self::assertSame([
            'kind' => 'student_alert',
            'alert_id' => 91,
            'student_id' => 24,
            'title' => 'تنبيه تعثر دراسي',
            'message' => 'تراجع ملحوظ في الأداء.',
            'severity' => 'urgent',
            'status' => 'new',
            'audience' => 'guardian',
            'detected_at' => Carbon::parse('2026-11-26 08:00:00')->toISOString(),
        ], $notification->toDatabase(new \\stdClass()));
    }
}
