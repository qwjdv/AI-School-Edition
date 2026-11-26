<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timetable_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teaching_assignment_id')
                ->constrained('teaching_assignments')
                ->restrictOnDelete();
            $table->foreignId('section_id')
                ->constrained('sections')
                ->restrictOnDelete();
            // 0 = Sunday ... 6 = Saturday
            $table->unsignedTinyInteger('day_of_week');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('room', 100)->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(
                ['section_id', 'day_of_week', 'starts_at'],
                'timetable_section_day_start_unique'
            );
            $table->index(
                ['teaching_assignment_id', 'day_of_week', 'is_active'],
                'timetable_assignment_day_active_index'
            );
            $table->index(
                ['section_id', 'day_of_week', 'is_active'],
                'timetable_section_day_active_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetable_entries');
    }
};
