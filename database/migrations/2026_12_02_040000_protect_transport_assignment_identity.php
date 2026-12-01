<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER student_transport_assignments_identity_immutable
                BEFORE UPDATE ON student_transport_assignments
                WHEN NEW.enrollment_id IS NOT OLD.enrollment_id
                    OR NEW.branch_id IS NOT OLD.branch_id
                    OR NEW.academic_year_id IS NOT OLD.academic_year_id
                    OR NEW.route_id IS NOT OLD.route_id
                    OR NEW.vehicle_id IS NOT OLD.vehicle_id
                    OR NEW.stop_id IS NOT OLD.stop_id
                    OR NEW.start_date IS NOT OLD.start_date
                BEGIN
                    SELECT RAISE(ABORT, 'Transport assignment identity cannot be changed.');
                END;
            SQL);

            return;
        }

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER student_transport_assignments_identity_immutable
                BEFORE UPDATE ON student_transport_assignments
                FOR EACH ROW
                BEGIN
                    IF NOT (NEW.enrollment_id <=> OLD.enrollment_id)
                        OR NOT (NEW.branch_id <=> OLD.branch_id)
                        OR NOT (NEW.academic_year_id <=> OLD.academic_year_id)
                        OR NOT (NEW.route_id <=> OLD.route_id)
                        OR NOT (NEW.vehicle_id <=> OLD.vehicle_id)
                        OR NOT (NEW.stop_id <=> OLD.stop_id)
                        OR NOT (NEW.start_date <=> OLD.start_date)
                    THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Transport assignment identity cannot be changed.';
                    END IF;
                END
            SQL);

            return;
        }

        throw new RuntimeException('Transport assignment identity protection requires SQLite or MySQL/MariaDB.');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS student_transport_assignments_identity_immutable');
    }
};
