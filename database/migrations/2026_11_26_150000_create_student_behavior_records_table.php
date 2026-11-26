<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_behavior_records', function (Blueprint $table) {
            $table->id();

            $table->foreignId('student_id')
                ->constrained('students')
                ->restrictOnDelete();

            $table->unsignedBigInteger('enrollment_id')->nullable();

            $table->foreignId('recorded_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->enum('category', [
                'academic_engagement',
                'participation',
                'positive_conduct',
                'conduct_concern',
                'peer_interaction',
                'other',
            ]);

            $table->enum('severity', [
                'info',
                'low',
                'moderate',
                'high',
            ])->default('info');

            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->text('action_taken')->nullable();
            $table->dateTime('observed_at');

            $table->timestamps();

            $table->foreign(
                ['student_id', 'enrollment_id'],
                'behavior_records_student_enrollment_fk'
            )->references(['student_id', 'id'])
                ->on('enrollments')
                ->restrictOnDelete();

            $table->index(
                ['student_id', 'observed_at'],
                'behavior_records_student_date_index'
            );
            $table->index(
                ['enrollment_id', 'category', 'observed_at'],
                'behavior_records_enrollment_category_date_index'
            );
            $table->index(
                ['severity', 'observed_at'],
                'behavior_records_severity_date_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_behavior_records');
    }
};
