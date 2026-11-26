
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teaching_assignments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('teacher_id')
                ->constrained('staff')
                ->restrictOnDelete();

            $table->foreignId('subject_id')
                ->constrained('subjects')
                ->restrictOnDelete();

            $table->foreignId('section_id')
                ->constrained('sections')
                ->restrictOnDelete();

            $table->foreignId('academic_year_id')
                ->constrained('academic_years')
                ->restrictOnDelete();

            $table->timestamps();

            $table->unique(
                ['teacher_id', 'subject_id', 'section_id', 'academic_year_id'],
                'teaching_assignments_unique'
            );

            $table->index(
                ['section_id', 'academic_year_id'],
                'teaching_assignments_section_year_index'
            );

            $table->index(
                ['teacher_id', 'academic_year_id'],
                'teaching_assignments_teacher_year_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teaching_assignments');
    }
};
