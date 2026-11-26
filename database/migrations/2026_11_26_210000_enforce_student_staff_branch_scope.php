<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->unique(['branch_id', 'id'], 'students_branch_id_unique');
            $table->foreign(['institution_id', 'branch_id'], 'students_institution_branch_fk')
                ->references(['institution_id', 'id'])->on('branches')->restrictOnDelete();
        });

        Schema::table('staff', function (Blueprint $table) {
            $table->unique(['branch_id', 'id'], 'staff_branch_id_unique');
            $table->foreign(['institution_id', 'branch_id'], 'staff_institution_branch_fk')
                ->references(['institution_id', 'id'])->on('branches')->restrictOnDelete();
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
                DB::statement("ALTER TABLE `{$tableName}` DROP INDEX `{$name}`");
            }
        };

        Schema::table('staff', function (Blueprint $table) use ($dropForeign) {
            $dropForeign($table, 'staff', 'staff_institution_branch_fk', ['institution_id', 'branch_id']);
            $table->dropUnique('staff_branch_id_unique');
        });

        Schema::table('students', function (Blueprint $table) use ($dropForeign) {
            $dropForeign($table, 'students', 'students_institution_branch_fk', ['institution_id', 'branch_id']);
            $table->dropUnique('students_branch_id_unique');
        });
    }
};
