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
            // Remove enrollment-scoped child constraints before their candidate keys.
            $dropScopedForeignKeys = function (string $child, string $parent): void {
                $constraints = \\Illuminate\\Support\\Facades\\DB::select(
                    'SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                       AND REFERENCED_TABLE_NAME = ?
                     GROUP BY CONSTRAINT_NAME
                     HAVING SUM(COLUMN_NAME = \'enrollment_id\') > 0',
                    [$child, $parent]
                );

                foreach ($constraints as $constraint) {
                    $name = str_replace('`', '', $constraint->CONSTRAINT_NAME);
                    \\Illuminate\\Support\\Facades\\DB::statement(
                        'ALTER TABLE `'.$child.'` DROP FOREIGN KEY `'.$name.'`'
                    );
                }
            };

            $dropScopedForeignKeys('student_interventions', 'student_alerts');
            $dropScopedForeignKeys('student_interventions', 'student_risk_assessments');
            $dropScopedForeignKeys('student_alerts', 'student_risk_assessments');

            Schema::table('student_alerts', function (Blueprint $table) {
                $table->dropUnique('student_alert_case_enrollment_unique');
            });
        }

        Schema::table('student_risk_assessments', function (Blueprint $table) {
            $table->dropUnique('risk_assessment_case_enrollment_unique');
        });
    }
};
