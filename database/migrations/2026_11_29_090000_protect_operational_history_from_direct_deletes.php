<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLES = [
        'student_alerts',
        'student_risk_assessments',
        'student_interventions',
        'student_transport_assignments',
        'library_loans',
    ];

    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        foreach (self::TABLES as $table) {
            $trigger = $table.'_prevent_delete';

            if ($driver === 'sqlite') {
                DB::unprepared("CREATE TRIGGER {$trigger} BEFORE DELETE ON {$table}
                    BEGIN
                        SELECT RAISE(ABORT, 'Historical records cannot be deleted.');
                    END;");
                continue;
            }

            if ($driver === 'mysql') {
                DB::unprepared("CREATE TRIGGER {$trigger} BEFORE DELETE ON {$table}
                    FOR EACH ROW
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Historical records cannot be deleted.'");
                continue;
            }

            throw new RuntimeException('Historical record protection requires SQLite or MySQL/MariaDB.');
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$table.'_prevent_delete');
        }
    }
};
