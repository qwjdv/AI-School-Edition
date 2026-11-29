<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        foreach (['attendance_records', 'grades'] as $table) {
            $trigger = $table.'_prevent_delete';

            if ($driver === 'sqlite') {
                DB::unprepared("CREATE TRIGGER {$trigger} BEFORE DELETE ON {$table}
                    BEGIN
                        SELECT RAISE(ABORT, 'Academic history records cannot be deleted.');
                    END;");
                continue;
            }

            if ($driver === 'mysql') {
                DB::unprepared("CREATE TRIGGER {$trigger} BEFORE DELETE ON {$table}
                    FOR EACH ROW
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Academic history records cannot be deleted.'");
                continue;
            }

            throw new RuntimeException('Academic history protection requires SQLite or MySQL/MariaDB.');
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS grades_prevent_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS attendance_records_prevent_delete');
    }
};
