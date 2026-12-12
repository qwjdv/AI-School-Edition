<?php

namespace Tests\Feature;

use App\Models\NotificationDelivery;
use App\Models\User;
use App\Models\UserDeviceToken;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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

    public function test_notification_delivery_is_linked_to_a_database_notification_and_device(): void
    {
        $user = User::factory()->create();
        $token = 'delivery-fcm-token-'.Str::random(40);

        $device = UserDeviceToken::query()->create([
            'user_id' => $user->id,
            'platform' => 'android',
            'token' => $token,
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

        // Delivery history survives deletion of an inbox item or device registration.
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
        $token = 'foreign-device-token-'.Str::random(40);

        $device = UserDeviceToken::query()->create([
            'user_id' => $deviceOwner->id,
            'platform' => 'android',
            'token' => $token,
        ]);

        $notificationId = (string) Str::uuid();
        $recipient->notifications()->create([
            'id' => $notificationId,
            'type' => 'App\\Notifications\\StudentAlertNotification',
            'data' => ['kind' => 'student_alert'],
        ]);

        $this->expectException(QueryException::class);

        NotificationDelivery::query()->create([
            'notification_id' => $notificationId,
            'recipient_user_id' => $recipient->id,
            'user_device_token_id' => $device->id,
            'provider' => 'fcm',
            'status' => 'pending',
        ]);
    }

    public function test_revoking_a_device_keeps_its_registration_for_audit_and_excludes_it_from_active_scope(): void
    {
        $user = User::factory()->create();
        $token = 'revoked-fcm-token-'.Str::random(40);

        $device = UserDeviceToken::query()->create([
            'user_id' => $user->id,
            'platform' => 'android',
            'token' => $token,
        ]);

        $device->update(['revoked_at' => now()]);

        $this->assertDatabaseHas('user_device_tokens', ['id' => $device->id]);
        $this->assertSame(0, UserDeviceToken::query()->active()->count());
    }
}
