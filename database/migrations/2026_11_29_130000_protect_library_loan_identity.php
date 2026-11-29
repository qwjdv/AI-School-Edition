<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::unprepared("CREATE TRIGGER library_loans_identity_immutable
                BEFORE UPDATE ON library_loans
                WHEN NEW.enrollment_id IS NOT OLD.enrollment_id
                    OR NEW.branch_id IS NOT OLD.branch_id
                    OR NEW.academic_year_id IS NOT OLD.academic_year_id
                    OR NEW.copy_id IS NOT OLD.copy_id
                    OR NEW.loan_date IS NOT OLD.loan_date
                BEGIN
                    SELECT RAISE(ABORT, 'Library loan identity cannot be changed.');
                END;");
            return;
        }

        if ($driver === 'mysql') {
            DB::unprepared("CREATE TRIGGER library_loans_identity_immutable
                BEFORE UPDATE ON library_loans
                FOR EACH ROW
                BEGIN
                    IF NOT (NEW.enrollment_id <=> OLD.enrollment_id)
                        OR NOT (NEW.branch_id <=> OLD.branch_id)
                        OR NOT (NEW.academic_year_id <=> OLD.academic_year_id)
                        OR NOT (NEW.copy_id <=> OLD.copy_id)
                        OR NOT (NEW.loan_date <=> OLD.loan_date) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Library loan identity cannot be changed.';
                    END IF;
                END");
            return;
        }

        throw new RuntimeException('Library loan identity protection requires SQLite or MySQL/MariaDB.');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS library_loans_identity_immutable');
    }
};
