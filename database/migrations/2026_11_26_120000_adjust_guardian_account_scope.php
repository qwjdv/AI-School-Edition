<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guardians', function (Blueprint $table) {
            // MariaDB requires the existing FK to be removed before its supporting unique index.
            $table->dropForeign(['user_id']);
            $table->dropUnique(['user_id']);

            $table->unique(
                ['institution_id', 'user_id'],
                'guardians_institution_user_unique'
            );

            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        $duplicateUsers = DB::table('guardians')
            ->whereNotNull('user_id')
            ->select('user_id')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicateUsers) {
            throw new RuntimeException('لا يمكن استعادة قيد المستخدم الفريد عالمياً؛ يوجد مستخدم مرتبط بأكثر من مؤسسة.');
        }

        Schema::table('guardians', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropUnique('guardians_institution_user_unique');
            $table->unique('user_id');

            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }
};
