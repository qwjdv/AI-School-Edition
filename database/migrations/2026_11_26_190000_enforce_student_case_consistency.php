<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_risk_assessments', function (Blueprint $table) {
            $table->unique(['student_id', 'id'], 'risk_assessments_student_id_unique');
        });

        Schema::table('student_alerts', function (Blueprint $table) {
            $table->unique(['student_id', 'id'], 'student_alerts_student_id_unique');
            $table->foreign(['student_id', 'enrollment_id'], 'student_alerts_student_enrollment_fk')
                ->references(['student_id', 'id'])->on('enrollments')->restrictOnDelete();
            $table->foreign(['student_id', 'risk_assessment_id'], 'student_alerts_student_assessment_fk')
                ->references(['student_id', 'id'])->on('student_risk_assessments')->restrictOnDelete();
        });

        Schema::table('student_interventions', function (Blueprint $table) {
            $table->foreign(['student_id', 'enrollment_id'], 'interventions_student_enrollment_fk')
                ->references(['student_id', 'id'])->on('enrollments')->restrictOnDelete();
            $table->foreign(['student_id', 'risk_assessment_id'], 'interventions_student_assessment_fk')
                ->references(['student_id', 'id'])->on('student_risk_assessments')->restrictOnDelete();
            $table->foreign(['student_id', 'alert_id'], 'interventions_student_alert_fk')
                ->references(['student_id', 'id'])->on('student_alerts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('student_interventions', function (Blueprint $table) {
            $table->dropForeign('interventions_student_alert_fk');
            $table->dropForeign('interventions_student_assessment_fk');
            $table->dropForeign('interventions_student_enrollment_fk');
        });

        Schema::table('student_alerts', function (Blueprint $table) {
            $table->dropForeign('student_alerts_student_assessment_fk');
            $table->dropForeign('student_alerts_student_enrollment_fk');
            $table->dropUnique('student_alerts_student_id_unique');
        });

        Schema::table('student_risk_assessments', function (Blueprint $table) {
            $table->dropUnique('risk_assessments_student_id_unique');
        });
    }
};
