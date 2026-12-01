<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TRIGGERS = [
        'exams_validate_marks_insert',
        'exams_validate_marks_update',
        'grades_validate_marks_insert',
        'grades_validate_marks_update',
        'attendance_validate_times_insert',
        'attendance_validate_times_update',
    ];

    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER exams_validate_marks_insert
                BEFORE INSERT ON exams
                WHEN NEW.total_marks <= 0
                    OR NEW.passing_marks < 0
                    OR NEW.passing_marks > NEW.total_marks
                BEGIN
                    SELECT RAISE(ABORT, 'Exam marks must have a positive total and a passing mark within the total.');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER exams_validate_marks_update
                BEFORE UPDATE ON exams
                WHEN NEW.total_marks <= 0
                    OR NEW.passing_marks < 0
                    OR NEW.passing_marks > NEW.total_marks
                BEGIN
                    SELECT RAISE(ABORT, 'Exam marks must have a positive total and a passing mark within the total.');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER grades_validate_marks_insert
                BEFORE INSERT ON grades
                WHEN NEW.marks_obtained < 0
                    OR NEW.marks_obtained > COALESCE(
                        (SELECT total_marks FROM exams WHERE id = NEW.exam_id),
                        -1
                    )
                BEGIN
                    SELECT RAISE(ABORT, 'A grade must be between zero and the exam total.');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER grades_validate_marks_update
                BEFORE UPDATE ON grades
                WHEN NEW.marks_obtained < 0
                    OR NEW.marks_obtained > COALESCE(
                        (SELECT total_marks FROM exams WHERE id = NEW.exam_id),
                        -1
                    )
                BEGIN
                    SELECT RAISE(ABORT, 'A grade must be between zero and the exam total.');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER attendance_validate_times_insert
                BEFORE INSERT ON attendance_records
                WHEN NEW.check_in IS NOT NULL
                    AND NEW.check_out IS NOT NULL
                    AND time(NEW.check_out) < time(NEW.check_in)
                BEGIN
                    SELECT RAISE(ABORT, 'Attendance check-out cannot be earlier than check-in.');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER attendance_validate_times_update
                BEFORE UPDATE ON attendance_records
                WHEN NEW.check_in IS NOT NULL
                    AND NEW.check_out IS NOT NULL
                    AND time(NEW.check_out) < time(NEW.check_in)
                BEGIN
                    SELECT RAISE(ABORT, 'Attendance check-out cannot be earlier than check-in.');
                END;
            SQL);

            return;
        }

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER exams_validate_marks_insert
                BEFORE INSERT ON exams
                FOR EACH ROW
                BEGIN
                    IF NEW.total_marks <= 0
                        OR NEW.passing_marks < 0
                        OR NEW.passing_marks > NEW.total_marks
                    THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Exam marks must have a positive total and a passing mark within the total.';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER exams_validate_marks_update
                BEFORE UPDATE ON exams
                FOR EACH ROW
                BEGIN
                    IF NEW.total_marks <= 0
                        OR NEW.passing_marks < 0
                        OR NEW.passing_marks > NEW.total_marks
                    THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Exam marks must have a positive total and a passing mark within the total.';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER grades_validate_marks_insert
                BEFORE INSERT ON grades
                FOR EACH ROW
                BEGIN
                    IF NEW.marks_obtained < 0
                        OR NEW.marks_obtained > (
                            SELECT total_marks FROM exams WHERE id = NEW.exam_id
                        )
                    THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'A grade must be between zero and the exam total.';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER grades_validate_marks_update
                BEFORE UPDATE ON grades
                FOR EACH ROW
                BEGIN
                    IF NEW.marks_obtained < 0
                        OR NEW.marks_obtained > (
                            SELECT total_marks FROM exams WHERE id = NEW.exam_id
                        )
                    THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'A grade must be between zero and the exam total.';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER attendance_validate_times_insert
                BEFORE INSERT ON attendance_records
                FOR EACH ROW
                BEGIN
                    IF NEW.check_in IS NOT NULL
                        AND NEW.check_out IS NOT NULL
                        AND NEW.check_out < NEW.check_in
                    THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Attendance check-out cannot be earlier than check-in.';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER attendance_validate_times_update
                BEFORE UPDATE ON attendance_records
                FOR EACH ROW
                BEGIN
                    IF NEW.check_in IS NOT NULL
                        AND NEW.check_out IS NOT NULL
                        AND NEW.check_out < NEW.check_in
                    THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Attendance check-out cannot be earlier than check-in.';
                    END IF;
                END
            SQL);

            return;
        }

        throw new RuntimeException('Academic record bounds require SQLite or MySQL/MariaDB.');
    }

    public function down(): void
    {
        foreach (self::TRIGGERS as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }
    }
};
