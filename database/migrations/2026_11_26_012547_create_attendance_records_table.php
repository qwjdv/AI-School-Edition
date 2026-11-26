
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();

            $table->foreignId('enrollment_id')
                ->constrained('enrollments')
                ->restrictOnDelete();

            $table->date('attendance_date');

            $table->enum('status', [
                'present',
                'absent',
                'late',
                'excused',
            ])->default('present');

            $table->time('check_in')->nullable();
            $table->time('check_out')->nullable();

            $table->foreignId('recorded_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->text('notes')->nullable();

            $table->timestamps();

            $table->unique(
                ['enrollment_id', 'attendance_date'],
                'attendance_enrollment_date_unique'
            );

            $table->index(
                ['attendance_date', 'status'],
                'attendance_date_status_index'
            );

            $table->index(
                ['recorded_by', 'attendance_date'],
                'attendance_recorder_date_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
    }
};
