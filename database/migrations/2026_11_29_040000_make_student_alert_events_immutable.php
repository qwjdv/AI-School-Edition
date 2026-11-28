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
                CREATE TRIGGER student_alert_events_prevent_update
                BEFORE UPDATE ON student_alert_events
                BEGIN
                    SELECT RAISE(ABORT, 'Student alert events are immutable.');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER student_alert_events_prevent_delete
                BEFORE DELETE ON student_alert_events
                BEGIN
                    SELECT RAISE(ABORT, 'Student alert events cannot be deleted.');
                END;
            SQL);

            return;
        }

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER student_alert_events_prevent_update
                BEFORE UPDATE ON student_alert_events
                FOR EACH ROW
                SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Student alert events are immutable.'
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER student_alert_events_prevent_delete
                BEFORE DELETE ON student_alert_events
                FOR EACH ROW
                SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Student alert events cannot be deleted.'
            SQL);

            return;
        }

        throw new RuntimeException('Immutable student alert events require SQLite or MySQL/MariaDB.');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS student_alert_events_prevent_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS student_alert_events_prevent_update');
    }
};
