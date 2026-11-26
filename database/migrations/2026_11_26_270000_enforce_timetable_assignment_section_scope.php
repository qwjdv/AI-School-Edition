<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('timetable_entries as entry')
            ->join('teaching_assignments as assignment', 'assignment.id', '=', 'entry.teaching_assignment_id')
            ->whereColumn('assignment.section_id', '<>', 'entry.section_id')
            ->exists()) {
            throw new RuntimeException('يوجد جدول حصة مرتبط بتكليف تدريس من شعبة مختلفة.');
        }

        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->unique(['id', 'section_id'], 'teaching_assignments_id_section_unique');
        });

        Schema::table('timetable_entries', function (Blueprint $table) {
            $table->foreign(['teaching_assignment_id', 'section_id'], 'timetable_assignment_section_fk')
                ->references(['id', 'section_id'])
                ->on('teaching_assignments')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('timetable_entries', function (Blueprint $table) {
            if (DB::getDriverName() === 'sqlite') {
                $table->dropForeign(['teaching_assignment_id', 'section_id']);
            } else {
                $table->dropForeign('timetable_assignment_section_fk');
            }
        });

        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->dropUnique('teaching_assignments_id_section_unique');
        });
    }
};
