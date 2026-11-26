<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $mismatchedGrades = DB::table('grades')
            ->join('exams', 'exams.id', '=', 'grades.exam_id')
            ->join('enrollments', 'enrollments.id', '=', 'grades.enrollment_id')
            ->where(function ($query) {
                $query->whereColumn('exams.section_id', '<>', 'enrollments.section_id')
                    ->orWhereColumn('exams.academic_year_id', '<>', 'enrollments.academic_year_id');
            })
            ->exists();

        if ($mismatchedGrades) {
            throw new RuntimeException('توجد درجات مرتبطة باختبار من شعبة أو سنة دراسية مختلفة عن تسجيل الطالب.');
        }

        Schema::table('exams', function (Blueprint $table) {
            $table->unique(['id', 'section_id', 'academic_year_id'], 'exams_id_section_year_unique');
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->unique(['id', 'section_id', 'academic_year_id'], 'enrollments_id_section_year_unique');
        });

        Schema::table('grades', function (Blueprint $table) {
            $table->unsignedBigInteger('section_id')->nullable()->after('enrollment_id');
            $table->unsignedBigInteger('academic_year_id')->nullable()->after('section_id');
        });

        DB::table('grades')->update([
            'section_id' => DB::raw('(SELECT section_id FROM exams WHERE exams.id = grades.exam_id)'),
            'academic_year_id' => DB::raw('(SELECT academic_year_id FROM exams WHERE exams.id = grades.exam_id)'),
        ]);

        if (DB::table('grades')->whereNull('section_id')->orWhereNull('academic_year_id')->exists()) {
            throw new RuntimeException('تعذر تحديد الشعبة أو السنة الدراسية لبعض الدرجات.');
        }

        Schema::table('grades', function (Blueprint $table) {
            $table->unsignedBigInteger('section_id')->nullable(false)->change();
            $table->unsignedBigInteger('academic_year_id')->nullable(false)->change();

            $table->foreign(['exam_id', 'section_id', 'academic_year_id'], 'grades_exam_section_year_fk')
                ->references(['id', 'section_id', 'academic_year_id'])->on('exams')->restrictOnDelete();

            $table->foreign(['enrollment_id', 'section_id', 'academic_year_id'], 'grades_enrollment_section_year_fk')
                ->references(['id', 'section_id', 'academic_year_id'])->on('enrollments')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('grades', function (Blueprint $table) {
            if (DB::connection()->getDriverName() === 'sqlite') {
                $table->dropForeign(['enrollment_id', 'section_id', 'academic_year_id']);
                $table->dropForeign(['exam_id', 'section_id', 'academic_year_id']);
            } else {
                $table->dropForeign('grades_enrollment_section_year_fk');
                $table->dropForeign('grades_exam_section_year_fk');
            }

            $table->dropColumn(['section_id', 'academic_year_id']);
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropUnique('enrollments_id_section_year_unique');
        });

        Schema::table('exams', function (Blueprint $table) {
            $table->dropUnique('exams_id_section_year_unique');
        });
    }
};
