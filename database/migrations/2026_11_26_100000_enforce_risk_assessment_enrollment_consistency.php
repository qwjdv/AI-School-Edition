<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The composite referenced key guarantees that an assessment's
        // student_id belongs to the same enrollment_id.
        Schema::table('enrollments', function (Blueprint $table) {
            $table->unique(
                ['student_id', 'id'],
                'enrollments_student_id_id_unique'
            );
        });

        Schema::table('student_risk_assessments', function (Blueprint $table) {
            $table->foreign(
                ['student_id', 'enrollment_id'],
                'risk_assessments_student_enrollment_fk'
            )->references(['student_id', 'id'])
                ->on('enrollments')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('student_risk_assessments', function (Blueprint $table) {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->dropForeign(['student_id', 'enrollment_id']);
            } else {
                $table->dropForeign('risk_assessments_student_enrollment_fk');
            }
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropUnique('enrollments_student_id_id_unique');
        });
    }
};
