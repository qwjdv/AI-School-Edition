<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasMismatchedAssignments = DB::table('teaching_assignments as assignment')
            ->join('sections', 'sections.id', '=', 'assignment.section_id')
            ->whereColumn('assignment.academic_year_id', '<>', 'sections.academic_year_id')
            ->exists();

        if ($hasMismatchedAssignments) {
            throw new RuntimeException(
                'توجد تكليفات تدريس بسنة دراسية لا تطابق السنة الدراسية للشعبة المرتبطة بها.'
            );
        }

        Schema::table('sections', function (Blueprint $table) {
            $table->unique(
                ['id', 'academic_year_id'],
                'sections_id_academic_year_unique'
            );
        });

        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->foreign(
                ['section_id', 'academic_year_id'],
                'assignments_section_academic_year_fk'
            )->references(['id', 'academic_year_id'])
                ->on('sections')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('teaching_assignments', function (Blueprint $table) {
            if (DB::connection()->getDriverName() === 'sqlite') {
                $table->dropForeign(['section_id', 'academic_year_id']);
            } else {
                $table->dropForeign('assignments_section_academic_year_fk');
            }
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->dropUnique('sections_id_academic_year_unique');
        });
    }
};
