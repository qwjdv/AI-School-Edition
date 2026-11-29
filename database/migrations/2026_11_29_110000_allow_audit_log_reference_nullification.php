<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_prevent_update');

        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER audit_logs_prevent_update
                BEFORE UPDATE ON audit_logs
                WHEN NEW.id IS NOT OLD.id
                    OR NEW.event IS NOT OLD.event
                    OR NEW.auditable_type IS NOT OLD.auditable_type
                    OR NEW.auditable_id IS NOT OLD.auditable_id
                    OR NEW.old_values IS NOT OLD.old_values
                    OR NEW.new_values IS NOT OLD.new_values
                    OR NEW.ip_address IS NOT OLD.ip_address
                    OR NEW.user_agent IS NOT OLD.user_agent
                    OR NEW.occurred_at IS NOT OLD.occurred_at
                    OR (NEW.institution_id IS NOT OLD.institution_id AND NEW.institution_id IS NOT NULL)
                    OR (NEW.branch_id IS NOT OLD.branch_id AND NEW.branch_id IS NOT NULL)
                    OR (NEW.actor_user_id IS NOT OLD.actor_user_id AND NEW.actor_user_id IS NOT NULL)
                BEGIN
                    SELECT RAISE(ABORT, 'Audit log records are immutable.');
                END;
            SQL);

            return;
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER audit_logs_prevent_update
                BEFORE UPDATE ON audit_logs
                FOR EACH ROW
                BEGIN
                    IF NOT (NEW.id <=> OLD.id)
                        OR NOT (NEW.event <=> OLD.event)
                        OR NOT (NEW.auditable_type <=> OLD.auditable_type)
                        OR NOT (NEW.auditable_id <=> OLD.auditable_id)
                        OR NOT (NEW.old_values <=> OLD.old_values)
                        OR NOT (NEW.new_values <=> OLD.new_values)
                        OR NOT (NEW.ip_address <=> OLD.ip_address)
                        OR NOT (NEW.user_agent <=> OLD.user_agent)
                        OR NOT (NEW.occurred_at <=> OLD.occurred_at)
                        OR (NOT (NEW.institution_id <=> OLD.institution_id) AND NEW.institution_id IS NOT NULL)
                        OR (NOT (NEW.branch_id <=> OLD.branch_id) AND NEW.branch_id IS NOT NULL)
                        OR (NOT (NEW.actor_user_id <=> OLD.actor_user_id) AND NEW.actor_user_id IS NOT NULL)
                    THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Audit log records are immutable.';
                    END IF;
                END
            SQL);

            return;
        }

        throw new RuntimeException('Audit reference nullification requires SQLite or MySQL/MariaDB.');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_prevent_update');

        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER audit_logs_prevent_update
                BEFORE UPDATE ON audit_logs
                BEGIN
                    SELECT RAISE(ABORT, 'Audit log records are immutable.');
                END;
            SQL);

            return;
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER audit_logs_prevent_update
                BEFORE UPDATE ON audit_logs
                FOR EACH ROW
                SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Audit log records are immutable.'
            SQL);

            return;
        }

        throw new RuntimeException('Audit reference nullification requires SQLite or MySQL/MariaDB.');
    }
};
