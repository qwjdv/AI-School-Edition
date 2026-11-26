
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();

            $table->foreignId('institution_id')
                ->constrained('institutions')
                ->restrictOnDelete();

            $table->foreignId('branch_id')
                ->constrained('branches')
                ->restrictOnDelete();

            $table->string('student_no', 50);
            $table->string('full_name', 200);

            $table->enum('gender', [
                'male',
                'female'
            ]);

            $table->date('birth_date')->nullable();
            $table->string('nationality', 100)->nullable();

            $table->string('phone', 30)->nullable();
            $table->text('address')->nullable();

            $table->string('photo_path')->nullable();

            $table->enum('status', [
                'active',
                'inactive',
                'graduated',
                'transferred'
            ])->default('active');

            $table->text('notes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            // منع تكرار الرقم المدرسي داخل المؤسسة
            $table->unique(
                ['institution_id', 'student_no'],
                'students_institution_number_unique'
            );

            // فهارس البحث
            $table->index(
                ['branch_id', 'status'],
                'students_branch_status_index'
            );

            $table->index(
                ['institution_id', 'full_name'],
                'students_institution_name_index'
            );

            $table->index(
                ['institution_id', 'status'],
                'students_institution_status_index'
            );

            $table->index(
                ['branch_id', 'full_name'],
                'students_branch_name_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
