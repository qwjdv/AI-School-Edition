<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->unique(
                ['institution_id', 'id'],
                'branches_institution_id_id_unique'
            );
        });

        Schema::table('user_roles', function (Blueprint $table) {
            $table->foreign(
                ['institution_id', 'branch_id'],
                'user_roles_institution_branch_fk'
            )->references(['institution_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        $dropForeign = function (Blueprint $table, string $tableName, string $name, array $columns): void {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->dropForeign($columns);
                return;
            }

            DB::statement("ALTER TABLE `{$tableName}` DROP FOREIGN KEY `{$name}`");

            $index = DB::selectOne(
                'SELECT COUNT(*) AS aggregate FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
                [$tableName, $name]
            );

            if ((int) $index->aggregate > 0) {
                $firstColumn = DB::selectOne(
                    'SELECT column_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? AND seq_in_index = 1',
                    [$tableName, $name]
                );

                $shared = $firstColumn ? DB::select(
                    'SELECT COUNT(*) AS aggregate FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name <> ? AND column_name = ? AND referenced_table_name IS NOT NULL',
                    [$tableName, $name, $firstColumn->column_name]
                ) : [];

                if (!$shared || (int) ($shared[0]->aggregate ?? 0) === 0) {
                    DB::statement("ALTER TABLE `{$tableName}` DROP INDEX `{$name}`");
                }
            }
        };

        Schema::table('user_roles', function (Blueprint $table) use ($dropForeign) {
            $dropForeign($table, 'user_roles', 'user_roles_institution_branch_fk', ['institution_id', 'branch_id']);
        });

        Schema::table('branches', function (Blueprint $table) use ($dropForeign) {
            $table->dropUnique('branches_institution_id_id_unique');
        });
    }
};
