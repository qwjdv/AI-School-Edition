<?php

namespace Tests\Feature;

use App\Models\DatabaseNotification;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Models\UserDeviceToken;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ParentMobileDeviceFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_multiple_encrypted_device_tokens(): void
    {
        $user = User::factory()->create();

        $firstToken = 'fcm-token-one-'.Str::random(40);
        $secondToken = 'fcm-token-two-'.Str::random(40);

        $first = UserDeviceToken::query()->create([
            'user_id' => $user->id,
            'platform' => 'android',
            'token' => $firstToken,
            'device_name' => 'Android phone',
            'last_seen_at' => now(),
        ]);

        $second = UserDeviceToken::query()->create([
            'user_id' => $user->id,
            'platform' => 'ios',
            'token' => $secondToken,
            'device_name' => 'iPhone',
            'last_seen_at' => now(),
        ]);

        $this->assertSame($firstToken, $first->fresh()->token);
        $this->assertSame($secondToken, $second->fresh()->token);
        $this->assertSame(hash('sha256', $firstToken), $first->fresh()->token_hash);
        $this->assertSame(hash('sha256', $secondToken), $second->fresh()->token_hash);
        $this->assertNotSame(
            $firstToken,
            $first->getRawOriginal('token'),
            'Push tokens must be encrypted at rest.'
        );
        $this->assertCount(2, $user->fresh()->deviceTokens);
    }

    public function test_a_push_token_hash_cannot_be_registered_twice(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $token = 'shared-fcm-token-'.Str::random(40);
        UserDeviceToken::query()->create([
            'user_id' => $firstUser->id,
            'platform' => 'android',
            'token' => $token,
        ]);

        $this->expectException(QueryException::class);

        UserDeviceToken::query()->create([
            'user_id' => $secondUser->id,
            'platform' => 'android',
            'token' => $token,
        ]);
    }

    public function test_user_notifications_use_the_custom_database_notification_model(): void
    {
        $user = User::factory()->create();

        $notification = $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\StudentAlertNotification',
            'data' => ['kind' => 'student_alert'],
        ]);

        $this->assertInstanceOf(DatabaseNotification::class, $notification);
        $this->assertInstanceOf(DatabaseNotification::class, $user->notifications()->first());
    }

    public function test_notification_delivery_history_survives_deleting_notification_and_device_without_losing_recipient(): void
    {
        $user = User::factory()->create();
        $device = UserDeviceToken::query()->create([
            'user_id' => $user->id,
            'platform' => 'android',
            'token' => 'delivery-fcm-token-'.Str::random(40),
        ]);

        $notificationId = (string) Str::uuid();
        $user->notifications()->create([
            'id' => $notificationId,
            'type' => 'App\\Notifications\\StudentAlertNotification',
            'data' => ['kind' => 'student_alert', 'audience' => 'guardian'],
        ]);

        $delivery = NotificationDelivery::query()->create([
            'notification_id' => $notificationId,
            'recipient_user_id' => $user->id,
            'user_device_token_id' => $device->id,
            'provider' => 'fcm',
            'status' => 'pending',
            'attempts' => 0,
        ]);

        $this->assertSame($notificationId, $delivery->notification->id);
        $this->assertSame($user->id, $delivery->recipient->id);
        $this->assertSame($device->id, $delivery->deviceToken->id);
        $this->assertSame($user->id, $delivery->deviceToken->user_id);
        $this->assertSame(1, $device->deliveries()->count());
        $this->assertSame(1, $user->notifications()->first()->deliveries()->count());

        $user->notifications()->whereKey($notificationId)->delete();
        $device->delete();

        $this->assertDatabaseHas('notification_deliveries', [
            'id' => $delivery->id,
            'notification_id' => null,
            'recipient_user_id' => $user->id,
            'user_device_token_id' => null,
        ]);
    }

    public function test_delivery_cannot_target_a_device_owned_by_another_user(): void
    {
        $recipient = User::factory()->create();
        $deviceOwner = User::factory()->create();
        $device = UserDeviceToken::query()->create([
            'user_id' => $deviceOwner->id,
            'platform' => 'android',
            'token' => 'foreign-device-token-'.Str::random(40),
        ]);

        $notificationId = (string) Str::uuid();
        $recipient->notifications()->create([
            'id' => $notificationId,
            'type' => 'App\\Notifications\\StudentAlertNotification',
            'data' => ['kind' => 'student_alert'],
        ]);

        $this->expectException(ValidationException::class);

        NotificationDelivery::query()->create([
            'notification_id' => $notificationId,
            'recipient_user_id' => $recipient->id,
            'user_device_token_id' => $device->id,
            'provider' => 'fcm',
            'status' => 'pending',
        ]);
    }

    public function test_delivery_cannot_reference_another_users_database_notification(): void
    {
        $recipient = User::factory()->create();
        $notificationOwner = User::factory()->create();
        $notification = $notificationOwner->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\StudentAlertNotification',
            'data' => ['kind' => 'student_alert'],
        ]);

        $this->expectException(ValidationException::class);

        NotificationDelivery::query()->create([
            'notification_id' => $notification->id,
            'recipient_user_id' => $recipient->id,
            'user_device_token_id' => null,
            'provider' => 'fcm',
            'status' => 'pending',
        ]);
    }

    public function test_device_registration_cannot_be_reassigned_to_another_user(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $device = UserDeviceToken::query()->create([
            'user_id' => $owner->id,
            'platform' => 'android',
            'token' => 'immutable-owner-token-'.Str::random(40),
        ]);

        $this->expectException(ValidationException::class);

        $device->update(['user_id' => $otherUser->id]);
    }


    public function test_database_rejects_direct_delivery_writes_with_a_foreign_device_owner(): void
    {
        $recipient = User::factory()->create();
        $deviceOwner = User::factory()->create();
        $device = UserDeviceToken::query()->create([
            'user_id' => $deviceOwner->id,
            'platform' => 'android',
            'token' => 'direct-write-device-token-'.Str::random(40),
        ]);

        $notification = $recipient->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\StudentAlertNotification',
            'data' => ['kind' => 'student_alert'],
        ]);

        $this->expectException(QueryException::class);

        DB::table('notification_deliveries')->insert([
            'notification_id' => $notification->id,
            'recipient_user_id' => $recipient->id,
            'user_device_token_id' => $device->id,
            'provider' => 'fcm',
            'status' => 'pending',
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_database_rejects_delivery_rows_without_a_recipient(): void
    {
        $user = User::factory()->create();
        $notification = $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\StudentAlertNotification',
            'data' => ['kind' => 'student_alert'],
        ]);

        $this->expectException(QueryException::class);

        DB::table('notification_deliveries')->insert([
            'notification_id' => $notification->id,
            'recipient_user_id' => null,
            'provider' => 'fcm',
            'status' => 'pending',
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_database_rejects_direct_delivery_writes_with_another_users_notification(): void
    {
        $recipient = User::factory()->create();
        $notificationOwner = User::factory()->create();
        $notification = $notificationOwner->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\StudentAlertNotification',
            'data' => ['kind' => 'student_alert'],
        ]);

        $this->expectException(QueryException::class);

        DB::table('notification_deliveries')->insert([
            'notification_id' => $notification->id,
            'recipient_user_id' => $recipient->id,
            'provider' => 'fcm',
            'status' => 'pending',
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_database_rejects_changing_a_delivery_to_another_users_notification(): void
    {
        $recipient = User::factory()->create();
        $notificationOwner = User::factory()->create();
        $notification = $recipient->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\StudentAlertNotification',
            'data' => ['kind' => 'student_alert'],
        ]);
        $foreignNotification = $notificationOwner->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\StudentAlertNotification',
            'data' => ['kind' => 'student_alert'],
        ]);
        $delivery = NotificationDelivery::query()->create([
            'notification_id' => $notification->id,
            'recipient_user_id' => $recipient->id,
            'provider' => 'fcm',
            'status' => 'pending',
        ]);

        $this->expectException(QueryException::class);

        DB::table('notification_deliveries')
            ->where('id', $delivery->id)
            ->update(['notification_id' => $foreignNotification->id]);
    }

    public function test_database_rejects_clearing_a_live_delivery_recipient(): void
    {
        $user = User::factory()->create();
        $notification = $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\StudentAlertNotification',
            'data' => ['kind' => 'student_alert'],
        ]);
        $delivery = NotificationDelivery::query()->create([
            'notification_id' => $notification->id,
            'recipient_user_id' => $user->id,
            'provider' => 'fcm',
            'status' => 'pending',
        ]);

        $this->expectException(QueryException::class);

        DB::table('notification_deliveries')
            ->where('id', $delivery->id)
            ->update(['recipient_user_id' => null]);
    }

    public function test_deleting_a_recipient_keeps_delivery_history_and_nulls_its_recipient_reference(): void
    {
        $user = User::factory()->create();
        $notification = $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\StudentAlertNotification',
            'data' => ['kind' => 'student_alert'],
        ]);
        $device = UserDeviceToken::query()->create([
            'user_id' => $user->id,
            'platform' => 'android',
            'token' => 'deleted-recipient-token-'.Str::random(40),
        ]);
        $delivery = NotificationDelivery::query()->create([
            'notification_id' => $notification->id,
            'recipient_user_id' => $user->id,
            'user_device_token_id' => $device->id,
            'provider' => 'fcm',
            'status' => 'pending',
        ]);

        $user->delete();

        $this->assertDatabaseHas('notification_deliveries', [
            'id' => $delivery->id,
            'notification_id' => null,
            'recipient_user_id' => null,
            'user_device_token_id' => null,
        ]);
    }

    public function test_database_rejects_direct_device_owner_changes(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $device = UserDeviceToken::query()->create([
            'user_id' => $owner->id,
            'platform' => 'android',
            'token' => 'direct-owner-change-token-'.Str::random(40),
        ]);

        $this->expectException(QueryException::class);

        DB::table('user_device_tokens')
            ->where('id', $device->id)
            ->update(['user_id' => $otherUser->id]);
    }

    public function test_revoking_a_device_keeps_its_registration_for_audit_and_excludes_it_from_active_scope(): void
    {
        $user = User::factory()->create();
        $device = UserDeviceToken::query()->create([
            'user_id' => $user->id,
            'platform' => 'android',
            'token' => 'revoked-fcm-token-'.Str::random(40),
        ]);

        $device->update(['revoked_at' => now()]);

        $this->assertDatabaseHas('user_device_tokens', ['id' => $device->id]);
        $this->assertSame(0, UserDeviceToken::query()->active()->count());
    }
}
