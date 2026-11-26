<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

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
        Schema::table('student_transport_assignments', function (Blueprint $table) {
            $table->dropIndex('transport_assignment_enrollment_year_status_index');
            $table->unique(['enrollment_id', 'academic_year_id'], 'transport_assignment_enrollment_year_unique');
        });
    }
};
