<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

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

            Schema::table('student_risk_assessments', function (Blueprint $table) {
                $table->dropUnique('risk_assessment_case_enrollment_unique');
            });
        } else {
            // Remove all enrollment-scoped foreign keys before their candidate keys.
            $dropForeignKeys = function (string $child, string $parent): void {
                $constraints = DB::select(
                    'SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                       AND REFERENCED_TABLE_NAME = ?
                     GROUP BY CONSTRAINT_NAME',
                    [$child, $parent]
                );
                foreach ($constraints as $constraint) {
                    $name = $constraint->CONSTRAINT_NAME;
                    DB::statement("ALTER TABLE {$child} DROP FOREIGN KEY {$name}");
                }
            };

            $dropForeignKeys('student_interventions', 'student_alerts');
            $dropForeignKeys('student_interventions', 'student_risk_assessments');
            $dropForeignKeys('student_alerts', 'student_risk_assessments');

            Schema::table('student_alerts', function (Blueprint $table) {
                $table->dropUnique('student_alert_case_enrollment_unique');
            });

            // Remove the new parent key before restoring the older two-column FKs.
            Schema::table('student_risk_assessments', function (Blueprint $table) {
                $table->dropUnique('risk_assessment_case_enrollment_unique');
            });

            // Restore the composite constraints that existed before this migration.
            DB::statement(
                'ALTER TABLE student_alerts ADD CONSTRAINT student_alerts_student_assessment_fk FOREIGN KEY (student_id, risk_assessment_id) REFERENCES student_risk_assessments (student_id, id) ON DELETE RESTRICT'
            );
            DB::statement(
                'ALTER TABLE student_interventions ADD CONSTRAINT interventions_student_assessment_fk FOREIGN KEY (student_id, risk_assessment_id) REFERENCES student_risk_assessments (student_id, id) ON DELETE RESTRICT'
            );
            DB::statement(
                'ALTER TABLE student_interventions ADD CONSTRAINT interventions_student_alert_fk FOREIGN KEY (student_id, alert_id) REFERENCES student_alerts (student_id, id) ON DELETE RESTRICT'
            );
        }

    }
};
