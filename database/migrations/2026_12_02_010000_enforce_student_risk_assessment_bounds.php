<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration
{
    private const TRIGGERS = [
        'student_risk_assessments_validate_insert',
        'student_risk_assessments_validate_update',
    ];

    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER student_risk_assessments_validate_insert
                BEFORE INSERT ON student_risk_assessments
                WHEN NEW.risk_score < 0
                    OR NEW.risk_score > 100
                    OR (
                        NEW.confidence_score IS NOT NULL
                        AND (NEW.confidence_score < 0 OR NEW.confidence_score > 100)
                    )
                    OR (
                        NEW.period_start IS NOT NULL
                        AND NEW.period_end IS NOT NULL
                        AND NEW.period_start > NEW.period_end
                    )
                BEGIN
                    SELECT RAISE(ABORT, 'Student risk assessment values are outside their allowed ranges.');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER student_risk_assessments_validate_update
                BEFORE UPDATE ON student_risk_assessments
                WHEN NEW.risk_score < 0
                    OR NEW.risk_score > 100
                    OR (
                        NEW.confidence_score IS NOT NULL
                        AND (NEW.confidence_score < 0 OR NEW.confidence_score > 100)
                    )
                    OR (
                        NEW.period_start IS NOT NULL
                        AND NEW.period_end IS NOT NULL
                        AND NEW.period_start > NEW.period_end
                    )
                BEGIN
                    SELECT RAISE(ABORT, 'Student risk assessment values are outside their allowed ranges.');
                END;
            SQL);

            return;
        }

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER student_risk_assessments_validate_insert
                BEFORE INSERT ON student_risk_assessments
                FOR EACH ROW
                BEGIN
                    IF NEW.risk_score < 0
                        OR NEW.risk_score > 100
                        OR (
                            NEW.confidence_score IS NOT NULL
                            AND (NEW.confidence_score < 0 OR NEW.confidence_score > 100)
                        )
                        OR (
                            NEW.period_start IS NOT NULL
                            AND NEW.period_end IS NOT NULL
                            AND NEW.period_start > NEW.period_end
                        )
                    THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Student risk assessment values are outside their allowed ranges.';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER student_risk_assessments_validate_update
                BEFORE UPDATE ON student_risk_assessments
                FOR EACH ROW
                BEGIN
                    IF NEW.risk_score < 0
                        OR NEW.risk_score > 100
                        OR (
                            NEW.confidence_score IS NOT NULL
                            AND (NEW.confidence_score < 0 OR NEW.confidence_score > 100)
                        )
                        OR (
                            NEW.period_start IS NOT NULL
                            AND NEW.period_end IS NOT NULL
                            AND NEW.period_start > NEW.period_end
                        )
                    THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Student risk assessment values are outside their allowed ranges.';
                    END IF;
                END
            SQL);

            return;
        }

        throw new RuntimeException('Student risk assessment bounds require SQLite or MySQL/MariaDB.');
    }

    public function down(): void
    {
        foreach (self::TRIGGERS as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }
    }
};
