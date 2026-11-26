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
        $dropForeign = function (Blueprint $table, string $name, array $columns): void {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->dropForeign($columns);
                return;
            }

            $table->dropForeign($name);
        };

        Schema::table('user_roles', function (Blueprint $table) use ($dropForeign) {
            $dropForeign($table, 'user_roles_institution_branch_fk', ['institution_id', 'branch_id']);
        });

        Schema::table('branches', function (Blueprint $table) use ($dropForeign) {
            $table->dropUnique('branches_institution_id_id_unique');
        });
    }
};
