
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guardian_student', function (Blueprint $table) {
            $table->unsignedBigInteger('primary_student_key')
                ->nullable()
                ->storedAs('CASE WHEN is_primary = 1 THEN student_id ELSE NULL END');

            $table->unique(
                'primary_student_key',
                'guardian_student_one_primary_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('guardian_student', function (Blueprint $table) {
            $table->dropUnique('guardian_student_one_primary_unique');
            $table->dropColumn('primary_student_key');
        });
    }
};
