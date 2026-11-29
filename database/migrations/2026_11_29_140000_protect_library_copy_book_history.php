<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::unprepared("CREATE TRIGGER library_book_copies_book_immutable
                BEFORE UPDATE ON library_book_copies
                WHEN NEW.book_id IS NOT OLD.book_id
                    AND EXISTS (
                        SELECT 1 FROM library_loans WHERE copy_id = OLD.id
                    )
                BEGIN
                    SELECT RAISE(ABORT, 'A copy with loan history cannot be reassigned to another book.');
                END;");
            return;
        }

        if ($driver === 'mysql') {
            DB::unprepared("CREATE TRIGGER library_book_copies_book_immutable
                BEFORE UPDATE ON library_book_copies
                FOR EACH ROW
                BEGIN
                    IF NOT (NEW.book_id <=> OLD.book_id)
                        AND EXISTS (
                            SELECT 1 FROM library_loans WHERE copy_id = OLD.id
                        ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'A copy with loan history cannot be reassigned to another book.';
                    END IF;
                END");
            return;
        }

        throw new RuntimeException('Library copy history protection requires SQLite or MySQL/MariaDB.');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS library_book_copies_book_immutable');
    }
};
