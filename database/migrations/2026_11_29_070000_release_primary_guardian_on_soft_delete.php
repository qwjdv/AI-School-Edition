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
                CREATE TRIGGER guardians_release_primary_link_on_soft_delete
                AFTER UPDATE OF deleted_at ON guardians
                WHEN OLD.deleted_at IS NULL AND NEW.deleted_at IS NOT NULL
                BEGIN
                    UPDATE guardian_student
                    SET is_primary = 0,
                        can_receive_notifications = 0,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE guardian_id = NEW.id;
                END;
            SQL);

            return;
        }

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER guardians_release_primary_link_on_soft_delete
                AFTER UPDATE ON guardians
                FOR EACH ROW
                BEGIN
                    IF OLD.deleted_at IS NULL AND NEW.deleted_at IS NOT NULL THEN
                        UPDATE guardian_student
                        SET is_primary = 0,
                            can_receive_notifications = 0,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE guardian_id = NEW.id;
                    END IF;
                END
            SQL);

            return;
        }

        throw new RuntimeException('Guardian soft-delete relationship protection requires SQLite or MySQL/MariaDB.');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS guardians_release_primary_link_on_soft_delete');
    }
};
