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
                CREATE TRIGGER notification_deliveries_validate_insert
                BEFORE INSERT ON notification_deliveries
                WHEN (
                    (NEW.recipient_user_id IS NULL AND (NEW.notification_id IS NOT NULL OR NEW.user_device_token_id IS NOT NULL))
                ) OR (
                    NEW.user_device_token_id IS NOT NULL
                    AND (
                        NEW.recipient_user_id IS NULL
                        OR NOT EXISTS (
                            SELECT 1 FROM user_device_tokens
                            WHERE user_device_tokens.id = NEW.user_device_token_id
                            AND user_device_tokens.user_id = NEW.recipient_user_id
                        )
                    )
                ) OR (
                    NEW.notification_id IS NOT NULL
                    AND NEW.recipient_user_id IS NOT NULL
                    AND NOT EXISTS (
                        SELECT 1 FROM notifications
                        WHERE notifications.id = NEW.notification_id
                        AND notifications.notifiable_type = 'App\Models\User'
                        AND notifications.notifiable_id = NEW.recipient_user_id
                    )
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Notification delivery recipient, device, and notification ownership must match.');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER notification_deliveries_validate_update
                BEFORE UPDATE ON notification_deliveries
                WHEN (
                    (NEW.recipient_user_id IS NULL AND (
                        NEW.user_device_token_id IS NOT NULL
                        OR EXISTS (
                            SELECT 1 FROM notifications
                            INNER JOIN users ON users.id = notifications.notifiable_id
                            WHERE notifications.id = NEW.notification_id
                            AND notifications.notifiable_type = 'App\Models\User'
                        )
                    ))
                ) OR (
                    NEW.user_device_token_id IS NOT NULL
                    AND (
                        NEW.recipient_user_id IS NULL
                        OR NOT EXISTS (
                            SELECT 1 FROM user_device_tokens
                            WHERE user_device_tokens.id = NEW.user_device_token_id
                            AND user_device_tokens.user_id = NEW.recipient_user_id
                        )
                    )
                ) OR (
                    NEW.notification_id IS NOT NULL
                    AND NEW.recipient_user_id IS NOT NULL
                    AND NOT EXISTS (
                        SELECT 1 FROM notifications
                        WHERE notifications.id = NEW.notification_id
                        AND notifications.notifiable_type = 'App\Models\User'
                        AND notifications.notifiable_id = NEW.recipient_user_id
                    )
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Notification delivery recipient, device, and notification ownership must match.');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER notification_deliveries_clear_user_references
                BEFORE DELETE ON users
                BEGIN
                    UPDATE notification_deliveries
                    SET notification_id = NULL,
                        recipient_user_id = NULL,
                        user_device_token_id = NULL
                    WHERE recipient_user_id = OLD.id;
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER user_device_tokens_owner_immutable
                BEFORE UPDATE ON user_device_tokens
                WHEN NEW.user_id IS NOT OLD.user_id
                BEGIN
                    SELECT RAISE(ABORT, 'Device registration ownership cannot be changed.');
                END;
            SQL);

            return;
        }

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER notification_deliveries_validate_insert
                BEFORE INSERT ON notification_deliveries
                FOR EACH ROW
                BEGIN
                    IF (
                        (NEW.recipient_user_id IS NULL AND (NEW.notification_id IS NOT NULL OR NEW.user_device_token_id IS NOT NULL))
                    ) OR (
                        NEW.user_device_token_id IS NOT NULL
                        AND (
                            NEW.recipient_user_id IS NULL
                            OR NOT EXISTS (
                                SELECT 1 FROM user_device_tokens
                                WHERE user_device_tokens.id = NEW.user_device_token_id
                                AND user_device_tokens.user_id = NEW.recipient_user_id
                            )
                        )
                    ) OR (
                        NEW.notification_id IS NOT NULL
                        AND NEW.recipient_user_id IS NOT NULL
                        AND NOT EXISTS (
                            SELECT 1 FROM notifications
                            WHERE notifications.id = NEW.notification_id
                            AND notifications.notifiable_type = 'App\\Models\\User'
                            AND notifications.notifiable_id = NEW.recipient_user_id
                        )
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Notification delivery recipient, device, and notification ownership must match.';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER notification_deliveries_validate_update
                BEFORE UPDATE ON notification_deliveries
                FOR EACH ROW
                BEGIN
                    IF (
                        (NEW.recipient_user_id IS NULL AND (
                            NEW.user_device_token_id IS NOT NULL
                            OR EXISTS (
                                SELECT 1 FROM notifications
                                INNER JOIN users ON users.id = notifications.notifiable_id
                                WHERE notifications.id = NEW.notification_id
                                AND notifications.notifiable_type = 'App\\Models\\User'
                            )
                        ))
                    ) OR (
                        NEW.user_device_token_id IS NOT NULL
                        AND (
                            NEW.recipient_user_id IS NULL
                            OR NOT EXISTS (
                                SELECT 1 FROM user_device_tokens
                                WHERE user_device_tokens.id = NEW.user_device_token_id
                                AND user_device_tokens.user_id = NEW.recipient_user_id
                            )
                        )
                    ) OR (
                        NEW.notification_id IS NOT NULL
                        AND NEW.recipient_user_id IS NOT NULL
                        AND NOT EXISTS (
                            SELECT 1 FROM notifications
                            WHERE notifications.id = NEW.notification_id
                            AND notifications.notifiable_type = 'App\\Models\\User'
                            AND notifications.notifiable_id = NEW.recipient_user_id
                        )
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Notification delivery recipient, device, and notification ownership must match.';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER notification_deliveries_clear_user_references
                BEFORE DELETE ON users
                FOR EACH ROW
                BEGIN
                    UPDATE notification_deliveries
                    SET notification_id = NULL,
                        recipient_user_id = NULL,
                        user_device_token_id = NULL
                    WHERE recipient_user_id = OLD.id;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER user_device_tokens_owner_immutable
                BEFORE UPDATE ON user_device_tokens
                FOR EACH ROW
                BEGIN
                    IF NOT (NEW.user_id <=> OLD.user_id) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Device registration ownership cannot be changed.';
                    END IF;
                END
            SQL);

            return;
        }

        throw new RuntimeException('Notification delivery integrity requires SQLite or MySQL/MariaDB.');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS user_device_tokens_owner_immutable');
        DB::unprepared('DROP TRIGGER IF EXISTS notification_deliveries_clear_user_references');
        DB::unprepared('DROP TRIGGER IF EXISTS notification_deliveries_validate_update');
        DB::unprepared('DROP TRIGGER IF EXISTS notification_deliveries_validate_insert');
    }
};
