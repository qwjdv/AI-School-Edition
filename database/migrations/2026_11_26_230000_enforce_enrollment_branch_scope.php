<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->unsignedBigInteger('branch_id')->nullable()->after('student_id');
        });

        DB::table('enrollments')->update([
            'branch_id' => DB::raw(
                '(SELECT branch_id FROM students WHERE students.id = enrollments.student_id)'
            ),
        ]);

        if (DB::table('enrollments')->whereNull('branch_id')->exists()) {
            throw new RuntimeException('تعذر تحديد الفرع لبعض تسجيلات الطلاب.');
        }

        Schema::table('enrollments', function (Blueprint $table) {
            $table->unsignedBigInteger('branch_id')->nullable(false)->change();

            $table->foreign(['branch_id', 'student_id'], 'enrollments_branch_student_fk')
                ->references(['branch_id', 'id'])->on('students')->restrictOnDelete();

            $table->foreign(['section_id', 'branch_id'], 'enrollments_section_branch_fk')
                ->references(['id', 'branch_id'])->on('sections')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropForeign('enrollments_section_branch_fk');
            $table->dropForeign('enrollments_branch_student_fk');
            $table->dropColumn('branch_id');
        });
    }
};
