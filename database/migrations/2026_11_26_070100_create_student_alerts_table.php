<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_alerts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('student_id')
                ->constrained('students')
                ->restrictOnDelete();

            $table->foreignId('enrollment_id')
                ->nullable()
                ->constrained('enrollments')
                ->nullOnDelete();

            $table->foreignId('risk_assessment_id')
                ->nullable()
                ->constrained('student_risk_assessments')
                ->nullOnDelete();

            // A separate row can be created for each intended recipient.
            $table->foreignId('recipient_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('assigned_to')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->enum('category', [
                'attendance',
                'academic_performance',
                'repeated_absence',
                'missing_assessment',
                'general_risk',
            ]);

            $table->enum('severity', [
                'info',
                'warning',
                'urgent',
                'critical',
            ])->default('warning');

            $table->string('title', 180);
            $table->text('message');

            $table->enum('status', [
                'new',
                'acknowledged',
                'in_progress',
                'resolved',
                'dismissed',
            ])->default('new');

            $table->string('dedupe_key', 191)->nullable()->unique();
            $table->json('context')->nullable();

            $table->dateTime('detected_at');
            $table->dateTime('read_at')->nullable();
            $table->dateTime('acknowledged_at')->nullable();
            $table->dateTime('resolved_at')->nullable();

            $table->foreignId('acknowledged_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('resolved_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index(
                ['student_id', 'status', 'detected_at'],
                'student_alerts_student_status_date_index'
            );
            $table->index(
                ['recipient_user_id', 'status', 'detected_at'],
                'student_alerts_recipient_status_date_index'
            );
            $table->index(
                ['assigned_to', 'status'],
                'student_alerts_assignee_status_index'
            );
            $table->index(
                ['severity', 'status', 'detected_at'],
                'student_alerts_severity_status_date_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_alerts');
    }
};
