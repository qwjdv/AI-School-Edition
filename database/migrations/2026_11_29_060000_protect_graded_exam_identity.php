<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER exams_preserve_graded_identity
                BEFORE UPDATE ON exams
                WHEN EXISTS (SELECT 1 FROM grades WHERE exam_id = OLD.id)
                    AND (
                        NEW.institution_id IS NOT OLD.institution_id
                        OR NEW.section_id IS NOT OLD.section_id
                        OR NEW.subject_id IS NOT OLD.subject_id
                        OR NEW.academic_year_id IS NOT OLD.academic_year_id
                        OR NEW.term_id IS NOT OLD.term_id
                        OR NEW.exam_date IS NOT OLD.exam_date
                        OR NEW.total_marks < (
                            SELECT COALESCE(MAX(marks_obtained), 0)
                            FROM grades WHERE exam_id = OLD.id
                        )
                    )
                BEGIN
                    SELECT RAISE(ABORT, 'Exam identity cannot invalidate existing grades.');
                END;
            SQL);

            return;
        }

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER exams_preserve_graded_identity
                BEFORE UPDATE ON exams
                FOR EACH ROW
                BEGIN
                    IF EXISTS (SELECT 1 FROM grades WHERE exam_id = OLD.id)
                        AND (
                            NOT (NEW.institution_id <=> OLD.institution_id)
                            OR NOT (NEW.section_id <=> OLD.section_id)
                            OR NOT (NEW.subject_id <=> OLD.subject_id)
                            OR NOT (NEW.academic_year_id <=> OLD.academic_year_id)
                            OR NOT (NEW.term_id <=> OLD.term_id)
                            OR NOT (NEW.exam_date <=> OLD.exam_date)
                            OR NEW.total_marks < (
                                SELECT COALESCE(MAX(marks_obtained), 0)
                                FROM grades WHERE exam_id = OLD.id
                            )
                        )
                    THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Exam identity cannot invalidate existing grades.';
                    END IF;
                END
            SQL);

            return;
        }

        throw new RuntimeException('Graded exam protection requires SQLite or MySQL/MariaDB.');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS exams_preserve_graded_identity');
    }
};
