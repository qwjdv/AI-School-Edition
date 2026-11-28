<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_transport_assignments', function (Blueprint $table) {
            $table->dropUnique('transport_assignment_enrollment_year_unique');
            $table->index(['enrollment_id', 'academic_year_id', 'status'], 'transport_assignment_enrollment_year_status_index');
        });
    }

    public function down(): void
    {
        $hasHistory = DB::table('student_transport_assignments')
            ->select('enrollment_id', 'academic_year_id')
            ->groupBy('enrollment_id', 'academic_year_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasHistory) {
            throw new RuntimeException('لا يمكن إلغاء دعم تاريخ تكليفات النقل مع وجود أكثر من سجل لنفس تسجيل الطالب والسنة.');
        }

        Schema::table('student_transport_assignments', function (Blueprint $table) {
            $table->dropIndex('transport_assignment_enrollment_year_status_index');
            $table->unique(['enrollment_id', 'academic_year_id'], 'transport_assignment_enrollment_year_unique');
        });
    }
};
