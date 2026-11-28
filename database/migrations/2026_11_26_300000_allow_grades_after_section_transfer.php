<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->unique(['id', 'academic_year_id'], 'enrollments_id_year_unique');
        });

        Schema::table('grades', function (Blueprint $table) {
            if (DB::connection()->getDriverName() === 'sqlite') {
                $table->dropForeign(['enrollment_id', 'section_id', 'academic_year_id']);
            } else {
                $table->dropForeign('grades_enrollment_section_year_fk');
            }

            $table->foreign(['enrollment_id', 'academic_year_id'], 'grades_enrollment_year_fk')
                ->references(['id', 'academic_year_id'])
                ->on('enrollments')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        $hasTransferredGrades = DB::table('grades')
            ->join('enrollments', 'enrollments.id', '=', 'grades.enrollment_id')
            ->whereColumn('grades.section_id', '<>', 'enrollments.section_id')
            ->exists();

        if ($hasTransferredGrades) {
            throw new RuntimeException('لا يمكن التراجع عن دعم انتقال الشعب مع وجود درجات محفوظة في شعب سابقة.');
        }

        Schema::table('grades', function (Blueprint $table) {
            if (DB::connection()->getDriverName() === 'sqlite') {
                $table->dropForeign(['enrollment_id', 'academic_year_id']);
            } else {
                $table->dropForeign('grades_enrollment_year_fk');
            }

            $table->foreign(['enrollment_id', 'section_id', 'academic_year_id'], 'grades_enrollment_section_year_fk')
                ->references(['id', 'section_id', 'academic_year_id'])
                ->on('enrollments')
                ->restrictOnDelete();
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropUnique('enrollments_id_year_unique');
        });
    }
};
