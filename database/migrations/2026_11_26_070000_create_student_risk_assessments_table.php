<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_risk_assessments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('student_id')
                ->constrained('students')
                ->restrictOnDelete();

            $table->foreignId('enrollment_id')
                ->constrained('enrollments')
                ->restrictOnDelete();

            $table->enum('risk_level', [
                'low',
                'moderate',
                'high',
                'critical',
            ]);

            $table->unsignedTinyInteger('risk_score');
            $table->decimal('confidence_score', 5, 2)->nullable();

            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();

            // Structured evidence used by the assessment, not an unexplained score.
            $table->json('indicators')->nullable();
            $table->text('explanation')->nullable();
            $table->json('recommended_actions')->nullable();

            $table->string('model_version', 100)->nullable();
            $table->dateTime('assessed_at');

            $table->foreignId('reviewed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(
                ['student_id', 'assessed_at'],
                'risk_assessments_student_date_index'
            );
            $table->index(
                ['enrollment_id', 'risk_level', 'assessed_at'],
                'risk_assessments_enrollment_level_index'
            );
            $table->index(
                ['risk_level', 'assessed_at'],
                'risk_assessments_level_date_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_risk_assessments');
    }
};
