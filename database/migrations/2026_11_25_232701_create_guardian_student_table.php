
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guardian_student', function (Blueprint $table) {
            $table->id();

            $table->foreignId('student_id')
                ->constrained('students')
                ->cascadeOnDelete();

            $table->foreignId('guardian_id')
                ->constrained('guardians')
                ->cascadeOnDelete();

            $table->string('relationship', 50);

            $table->boolean('is_primary')->default(false);

            $table->boolean('can_receive_notifications')
                ->default(true);

            $table->timestamps();

            // منع تكرار ربط ولي الأمر بالطالب
            $table->unique(
                ['student_id', 'guardian_id'],
                'guardian_student_unique'
            );

            // فهارس البحث
            $table->index(
                ['guardian_id', 'is_primary'],
                'guardian_student_guardian_primary_index'
            );

            $table->index(
                ['student_id', 'is_primary'],
                'guardian_student_student_primary_index'
            );

            $table->index(
                ['guardian_id', 'can_receive_notifications'],
                'guardian_student_notifications_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guardian_student');
    }
};
