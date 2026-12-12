<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_device_tokens', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->string('platform', 20);
            $table->text('token');
            $table->char('token_hash', 64)->unique();
            $table->string('device_name', 150)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();

            $table->timestamps();

            // Required as the referenced key for the recipient/device composite foreign key.
            $table->unique(
                ['user_id', 'id'],
                'user_device_tokens_user_id_id_unique'
            );

            $table->index(
                ['user_id', 'revoked_at'],
                'user_device_tokens_user_active_index'
            );
            $table->index(
                ['platform', 'revoked_at'],
                'user_device_tokens_platform_active_index'
            );
        });

        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();

            $table->foreignUuid('notification_id')
                ->nullable()
                ->constrained('notifications')
                ->nullOnDelete();

            $table->foreignId('recipient_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->unsignedBigInteger('user_device_token_id')->nullable();

            // The composite key prevents recording a delivery to another user's device.
            $table->foreign(
                ['recipient_user_id', 'user_device_token_id'],
                'notification_deliveries_recipient_device_foreign'
            )->references(['user_id', 'id'])
                ->on('user_device_tokens')
                ->nullOnDelete();

            $table->string('provider', 30)->default('fcm');
            $table->string('status', 20)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('provider_message_id', 191)->nullable();
            $table->string('failure_code', 100)->nullable();
            $table->text('failure_message')->nullable();
            $table->timestamp('sent_at')->nullable();

            $table->timestamps();

            $table->unique(
                ['notification_id', 'user_device_token_id'],
                'notification_deliveries_notification_device_unique'
            );
            $table->index(
                'user_device_token_id',
                'notification_deliveries_device_index'
            );
            $table->index(
                ['status', 'created_at'],
                'notification_deliveries_status_created_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('user_device_tokens');
    }
};
