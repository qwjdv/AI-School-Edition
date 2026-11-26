<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_alert_events', function (Blueprint $table) {
            $table->id();

            $table->foreignId('alert_id')
                ->constrained('student_alerts')
                ->cascadeOnDelete();

            $table->foreignId('actor_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->enum('event_type', [
                'created',
                'read',
                'acknowledged',
                'assigned',
                'status_changed',
                'comment_added',
                'resolved',
                'dismissed',
                'reopened',
            ]);

            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->text('note')->nullable();
            $table->json('metadata')->nullable();
            $table->dateTime('occurred_at');

            $table->timestamps();

            $table->index(
                ['alert_id', 'occurred_at'],
                'student_alert_events_alert_date_index'
            );
            $table->index(
                ['actor_user_id', 'occurred_at'],
                'student_alert_events_actor_date_index'
            );
            $table->index(
                ['event_type', 'occurred_at'],
                'student_alert_events_type_date_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_alert_events');
    }
};
