<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('student_id')
                ->constrained('students')
                ->restrictOnDelete();

            $table->foreignId('section_id')
                ->constrained('sections')
                ->restrictOnDelete();

            $table->foreignId('academic_year_id')
                ->constrained('academic_years')
                ->restrictOnDelete();

            $table->date('enrollment_date');

            $table->enum('status', [
                'active',
                'completed',
                'withdrawn',
                'transferred',
            ])->default('active');

            $table->text('notes')->nullable();

            $table->timestamps();

            $table->unique(
                ['student_id', 'academic_year_id'],
                'enrollments_student_year_unique'
            );

            $table->index(
                ['section_id', 'academic_year_id', 'status'],
                'enrollments_section_year_status_index'
            );

            $table->index(
                ['student_id', 'status'],
                'enrollments_student_status_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
