<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('timetable_entries', function (Blueprint $table) {
            $table->dropUnique('timetable_section_day_start_unique');
        });
    }

    public function down(): void
    {
        $hasRepeatedSlots = DB::table('timetable_entries')
            ->select('section_id', 'day_of_week', 'starts_at')
            ->groupBy('section_id', 'day_of_week', 'starts_at')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasRepeatedSlots) {
            throw new RuntimeException(
                'لا يمكن استعادة قيد الجدول القديم مع وجود حصص تاريخية تشترك في الشعبة واليوم ووقت البداية.'
            );
        }

        Schema::table('timetable_entries', function (Blueprint $table) {
            $table->unique(
                ['section_id', 'day_of_week', 'starts_at'],
                'timetable_section_day_start_unique'
            );
        });
    }
};
