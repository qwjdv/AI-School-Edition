<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_interventions', function (Blueprint $table) {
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

            $table->foreignId('alert_id')
                ->nullable()
                ->constrained('student_alerts')
                ->nullOnDelete();

            $table->foreignId('assigned_to')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->enum('intervention_type', [
                'parent_contact',
                'academic_support',
                'attendance_follow_up',
                'counseling',
                'teacher_meeting',
                'other',
            ]);

            $table->string('title', 180);
            $table->text('description')->nullable();

            $table->enum('status', [
                'planned',
                'in_progress',
                'completed',
                'cancelled',
            ])->default('planned');

            $table->dateTime('planned_at')->nullable();
            $table->dateTime('due_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('next_review_at')->nullable();

            $table->text('outcome')->nullable();

            $table->enum('effectiveness', [
                'unknown',
                'ineffective',
                'partially_effective',
                'effective',
            ])->default('unknown');

            $table->timestamps();

            $table->index(
                ['student_id', 'status', 'due_at'],
                'student_interventions_student_status_due_index'
            );
            $table->index(
                ['assigned_to', 'status', 'due_at'],
                'student_interventions_assignee_status_due_index'
            );
            $table->index(
                ['next_review_at', 'status'],
                'student_interventions_review_status_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_interventions');
    }
};
