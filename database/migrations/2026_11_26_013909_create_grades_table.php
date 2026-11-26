
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grades', function (Blueprint $table) {
            $table->id();

            // الاختبار
            $table->foreignId('exam_id')
                ->constrained('exams')
                ->restrictOnDelete();

            // تسجيل الطالب الدراسي
            $table->foreignId('enrollment_id')
                ->constrained('enrollments')
                ->restrictOnDelete();

            // الدرجة المحصلة
            $table->decimal('marks_obtained', 8, 2);

            // حالة الدرجة
            $table->enum('status', [
                'graded',
                'absent',
                'excused'
            ])->default('graded');

            // ملاحظات على الدرجة
            $table->text('remarks')->nullable();

            // المستخدم الذي أدخل الدرجة
            $table->foreignId('entered_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            // منع تكرار درجة الطالب في الاختبار نفسه
            $table->unique(
                ['exam_id', 'enrollment_id'],
                'grades_exam_enrollment_unique'
            );

            $table->index(['enrollment_id', 'status']);
            $table->index('entered_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grades');
    }
};
