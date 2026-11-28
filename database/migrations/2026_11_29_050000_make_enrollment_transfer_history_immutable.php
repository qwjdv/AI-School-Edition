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
                CREATE TRIGGER enrollment_transfers_prevent_update
                BEFORE UPDATE ON enrollment_transfers
                BEGIN
                    SELECT RAISE(ABORT, 'Enrollment transfer history is immutable.');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER enrollment_transfers_prevent_delete
                BEFORE DELETE ON enrollment_transfers
                BEGIN
                    SELECT RAISE(ABORT, 'Enrollment transfer history cannot be deleted.');
                END;
            SQL);

            return;
        }

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER enrollment_transfers_prevent_update
                BEFORE UPDATE ON enrollment_transfers
                FOR EACH ROW
                SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Enrollment transfer history is immutable.'
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER enrollment_transfers_prevent_delete
                BEFORE DELETE ON enrollment_transfers
                FOR EACH ROW
                SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Enrollment transfer history cannot be deleted.'
            SQL);

            return;
        }

        throw new RuntimeException('Immutable enrollment transfer history requires SQLite or MySQL/MariaDB.');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS enrollment_transfers_prevent_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS enrollment_transfers_prevent_update');
    }
};
