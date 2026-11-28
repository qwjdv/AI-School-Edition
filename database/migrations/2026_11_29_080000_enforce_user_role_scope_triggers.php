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
                CREATE TRIGGER user_roles_validate_scope_insert
                BEFORE INSERT ON user_roles
                WHEN NOT EXISTS (
                    SELECT 1 FROM roles
                    WHERE roles.id = NEW.role_id
                    AND (
                        (roles.scope = 'platform' AND NEW.institution_id IS NULL AND NEW.branch_id IS NULL)
                        OR (roles.scope = 'institution' AND NEW.institution_id IS NOT NULL AND NEW.branch_id IS NULL)
                        OR (roles.scope = 'branch' AND NEW.institution_id IS NOT NULL AND NEW.branch_id IS NOT NULL)
                    )
                )
                BEGIN
                    SELECT RAISE(ABORT, 'User role assignment scope does not match role scope.');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER user_roles_validate_scope_update
                BEFORE UPDATE ON user_roles
                WHEN NOT EXISTS (
                    SELECT 1 FROM roles
                    WHERE roles.id = NEW.role_id
                    AND (
                        (roles.scope = 'platform' AND NEW.institution_id IS NULL AND NEW.branch_id IS NULL)
                        OR (roles.scope = 'institution' AND NEW.institution_id IS NOT NULL AND NEW.branch_id IS NULL)
                        OR (roles.scope = 'branch' AND NEW.institution_id IS NOT NULL AND NEW.branch_id IS NOT NULL)
                    )
                )
                BEGIN
                    SELECT RAISE(ABORT, 'User role assignment scope does not match role scope.');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER roles_prevent_incompatible_scope_change
                BEFORE UPDATE OF scope ON roles
                WHEN EXISTS (
                    SELECT 1 FROM user_roles
                    WHERE user_roles.role_id = OLD.id
                    AND NOT (
                        (NEW.scope = 'platform' AND user_roles.institution_id IS NULL AND user_roles.branch_id IS NULL)
                        OR (NEW.scope = 'institution' AND user_roles.institution_id IS NOT NULL AND user_roles.branch_id IS NULL)
                        OR (NEW.scope = 'branch' AND user_roles.institution_id IS NOT NULL AND user_roles.branch_id IS NOT NULL)
                    )
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Role scope cannot invalidate existing assignments.');
                END;
            SQL);

            return;
        }

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER user_roles_validate_scope_insert
                BEFORE INSERT ON user_roles
                FOR EACH ROW
                BEGIN
                    IF NOT EXISTS (
                        SELECT 1 FROM roles
                        WHERE roles.id = NEW.role_id
                        AND (
                            (roles.scope = 'platform' AND NEW.institution_id IS NULL AND NEW.branch_id IS NULL)
                            OR (roles.scope = 'institution' AND NEW.institution_id IS NOT NULL AND NEW.branch_id IS NULL)
                            OR (roles.scope = 'branch' AND NEW.institution_id IS NOT NULL AND NEW.branch_id IS NOT NULL)
                        )
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'User role assignment scope does not match role scope.';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER user_roles_validate_scope_update
                BEFORE UPDATE ON user_roles
                FOR EACH ROW
                BEGIN
                    IF NOT EXISTS (
                        SELECT 1 FROM roles
                        WHERE roles.id = NEW.role_id
                        AND (
                            (roles.scope = 'platform' AND NEW.institution_id IS NULL AND NEW.branch_id IS NULL)
                            OR (roles.scope = 'institution' AND NEW.institution_id IS NOT NULL AND NEW.branch_id IS NULL)
                            OR (roles.scope = 'branch' AND NEW.institution_id IS NOT NULL AND NEW.branch_id IS NOT NULL)
                        )
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'User role assignment scope does not match role scope.';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER roles_prevent_incompatible_scope_change
                BEFORE UPDATE ON roles
                FOR EACH ROW
                BEGIN
                    IF NOT (NEW.scope <=> OLD.scope) AND EXISTS (
                        SELECT 1 FROM user_roles
                        WHERE user_roles.role_id = OLD.id
                        AND NOT (
                            (NEW.scope = 'platform' AND user_roles.institution_id IS NULL AND user_roles.branch_id IS NULL)
                            OR (NEW.scope = 'institution' AND user_roles.institution_id IS NOT NULL AND user_roles.branch_id IS NULL)
                            OR (NEW.scope = 'branch' AND user_roles.institution_id IS NOT NULL AND user_roles.branch_id IS NOT NULL)
                        )
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Role scope cannot invalidate existing assignments.';
                    END IF;
                END
            SQL);

            return;
        }

        throw new RuntimeException('User role scope enforcement requires SQLite or MySQL/MariaDB.');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS roles_prevent_incompatible_scope_change');
        DB::unprepared('DROP TRIGGER IF EXISTS user_roles_validate_scope_update');
        DB::unprepared('DROP TRIGGER IF EXISTS user_roles_validate_scope_insert');
    }
};
