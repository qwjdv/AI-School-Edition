
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_roles', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->foreignId('role_id')
                ->constrained('roles')
                ->restrictOnDelete();

            $table->foreignId('institution_id')
                ->nullable()
                ->constrained('institutions')
                ->restrictOnDelete();

            $table->foreignId('branch_id')
                ->nullable()
                ->constrained('branches')
                ->restrictOnDelete();

            // أعمدة محسوبة لمعالجة NULL في الفهرس الفريد
            $table->unsignedBigInteger('institution_scope_key')
                ->storedAs('IFNULL(institution_id, 0)');

            $table->unsignedBigInteger('branch_scope_key')
                ->storedAs('IFNULL(branch_id, 0)');

            $table->timestamps();

            // منع تكرار الدور داخل النطاق نفسه
            $table->unique(
                [
                    'user_id',
                    'role_id',
                    'institution_scope_key',
                    'branch_scope_key'
                ],
                'user_roles_assignment_unique'
            );

            // فهارس لتحسين البحث
            $table->index(
                ['user_id', 'institution_id'],
                'user_roles_user_institution_index'
            );

            $table->index(
                ['user_id', 'branch_id'],
                'user_roles_user_branch_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_roles');
    }
};
