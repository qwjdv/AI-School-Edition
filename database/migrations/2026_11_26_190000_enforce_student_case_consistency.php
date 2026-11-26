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
        $dropForeign = function (Blueprint $table, string $tableName, string $name, array $columns): void {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->dropForeign($columns);
                return;
            }

            DB::statement("ALTER TABLE `{$tableName}` DROP FOREIGN KEY `{$name}`");

            $index = DB::selectOne(
                'SELECT COUNT(*) AS aggregate FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
                [$tableName, $name]
            );

            if ((int) $index->aggregate > 0) {
                DB::statement("ALTER TABLE `{$tableName}` DROP INDEX `{$name}`");
            }
        };

        Schema::table('student_interventions', function (Blueprint $table) use ($dropForeign) {
            $dropForeign($table, 'student_interventions', 'interventions_student_alert_fk', ['student_id', 'alert_id']);
            $dropForeign($table, 'student_interventions', 'interventions_student_assessment_fk', ['student_id', 'risk_assessment_id']);
            $dropForeign($table, 'student_interventions', 'interventions_student_enrollment_fk', ['student_id', 'enrollment_id']);
        });

        Schema::table('student_alerts', function (Blueprint $table) use ($dropForeign) {
            $dropForeign($table, 'student_alerts', 'student_alerts_student_assessment_fk', ['student_id', 'risk_assessment_id']);
            $dropForeign($table, 'student_alerts', 'student_alerts_student_enrollment_fk', ['student_id', 'enrollment_id']);
            $table->dropUnique('student_alerts_student_id_unique');
        });

        Schema::table('student_risk_assessments', function (Blueprint $table) use ($dropForeign) {
            $table->dropUnique('risk_assessments_student_id_unique');
        });
    }
};
