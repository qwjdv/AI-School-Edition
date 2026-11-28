<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_risk_assessments', function (Blueprint $table) {
            $table->unique(
                ['student_id', 'enrollment_id', 'id'],
                'risk_assessment_case_enrollment_unique'
            );
        });

        Schema::table('student_alerts', function (Blueprint $table) {
            $table->unique(
                ['student_id', 'enrollment_id', 'id'],
                'student_alert_case_enrollment_unique'
            );
            $table->foreign(
                ['student_id', 'enrollment_id', 'risk_assessment_id'],
                'student_alert_case_assessment_enrollment_fk'
            )->references(['student_id', 'enrollment_id', 'id'])
                ->on('student_risk_assessments')
                ->restrictOnDelete();
        });

        Schema::table('student_interventions', function (Blueprint $table) {
            $table->foreign(
                ['student_id', 'enrollment_id', 'risk_assessment_id'],
                'intervention_case_assessment_enrollment_fk'
            )->references(['student_id', 'enrollment_id', 'id'])
                ->on('student_risk_assessments')
                ->restrictOnDelete();
            $table->foreign(
                ['student_id', 'enrollment_id', 'alert_id'],
                'intervention_case_alert_enrollment_fk'
            )->references(['student_id', 'enrollment_id', 'id'])
                ->on('student_alerts')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        $sqlite = Schema::getConnection()->getDriverName() === 'sqlite';

        if ($sqlite) {
            Schema::table('student_interventions', function (Blueprint $table) {
                $table->dropForeign(['student_id', 'enrollment_id', 'alert_id']);
                $table->dropForeign(['student_id', 'enrollment_id', 'risk_assessment_id']);
            });

            Schema::table('student_alerts', function (Blueprint $table) {
                $table->dropForeign(['student_id', 'enrollment_id', 'risk_assessment_id']);
                $table->dropUnique('student_alert_case_enrollment_unique');
            });
        } else {
            // Use explicit constraint names for MariaDB/MySQL so the parent
            // candidate key is no longer referenced before it is removed.
            Schema::disableForeignKeyConstraints();
            \Illuminate\Support\Facades\DB::statement(
                'ALTER TABLE student_interventions DROP FOREIGN KEY intervention_case_alert_enrollment_fk'
            );
            \Illuminate\Support\Facades\DB::statement(
                'ALTER TABLE student_interventions DROP FOREIGN KEY intervention_case_assessment_enrollment_fk'
            );
            \Illuminate\Support\Facades\DB::statement(
                'ALTER TABLE student_alerts DROP FOREIGN KEY student_alert_case_assessment_enrollment_fk'
            );
            Schema::enableForeignKeyConstraints();

            Schema::table('student_alerts', function (Blueprint $table) {
                $table->dropUnique('student_alert_case_enrollment_unique');
            });
        }

        Schema::table('student_risk_assessments', function (Blueprint $table) {
            $table->dropUnique('risk_assessment_case_enrollment_unique');
        });
    }
};
