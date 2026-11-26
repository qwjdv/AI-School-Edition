<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A branch assignment must belong to the same institution scope.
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

        DB::statement("
            ALTER TABLE user_roles
            ADD CONSTRAINT user_roles_scope_consistency_chk
            CHECK (
                (institution_id IS NULL AND branch_id IS NULL)
                OR
                (institution_id IS NOT NULL AND branch_id IS NULL)
                OR
                (institution_id IS NOT NULL AND branch_id IS NOT NULL)
            )
        ");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE user_roles DROP CHECK user_roles_scope_consistency_chk');

        Schema::table('user_roles', function (Blueprint $table) {
            $table->dropForeign('user_roles_institution_branch_fk');
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->dropUnique('branches_institution_id_id_unique');
        });
    }
};
