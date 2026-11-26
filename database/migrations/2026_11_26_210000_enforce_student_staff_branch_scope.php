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
        Schema::table('staff', function (Blueprint $table) {
            $table->dropForeign('staff_institution_branch_fk');
            $table->dropUnique('staff_branch_id_unique');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropForeign('students_institution_branch_fk');
            $table->dropUnique('students_branch_id_unique');
        });
    }
};
