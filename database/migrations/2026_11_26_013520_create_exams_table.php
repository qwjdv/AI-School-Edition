
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exams', function (Blueprint $table) {
            $table->id();

            // المؤسسة التعليمية
            $table->foreignId('institution_id')
                ->constrained('institutions')
                ->restrictOnDelete();

            // الشعبة الدراسية
            $table->foreignId('section_id')
                ->constrained('sections')
                ->restrictOnDelete();

            // المادة الدراسية
            $table->foreignId('subject_id')
                ->constrained('subjects')
                ->restrictOnDelete();

            // السنة الدراسية والفصل الدراسي
            $table->foreignId('academic_year_id')
                ->constrained('academic_years')
                ->restrictOnDelete();

            $table->foreignId('term_id')
                ->constrained('terms')
                ->restrictOnDelete();

            // بيانات الاختبار
            $table->string('name', 150);
            $table->enum('exam_type', [
                'monthly',
                'midterm',
                'final',
                'practical',
                'oral',
                'other'
            ])->default('other');

            $table->date('exam_date');

            $table->decimal('total_marks', 8, 2);
            $table->decimal('passing_marks', 8, 2);

            $table->enum('status', [
                'scheduled',
                'in_progress',
                'completed',
                'cancelled'
            ])->default('scheduled');

            $table->text('notes')->nullable();

            // المستخدم الذي أنشأ الاختبار
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index(
                ['institution_id', 'academic_year_id', 'term_id'],
                'exams_institution_year_term_index'
            );

            $table->index(
                ['section_id', 'subject_id', 'exam_date'],
                'exams_section_subject_date_index'
            );

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exams');
    }
};
