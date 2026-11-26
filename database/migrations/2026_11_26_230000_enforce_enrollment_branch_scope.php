<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->unsignedBigInteger('branch_id')->nullable()->after('student_id');
        });

        DB::table('enrollments')->update([
            'branch_id' => DB::raw(
                '(SELECT branch_id FROM students WHERE students.id = enrollments.student_id)'
            ),
        ]);

        if (DB::table('enrollments')->whereNull('branch_id')->exists()) {
            throw new RuntimeException('تعذر تحديد الفرع لبعض تسجيلات الطلاب.');
        }

        Schema::table('enrollments', function (Blueprint $table) {
            $table->unsignedBigInteger('branch_id')->nullable(false)->change();

            $table->foreign(['branch_id', 'student_id'], 'enrollments_branch_student_fk')
                ->references(['branch_id', 'id'])->on('students')->restrictOnDelete();

            $table->foreign(['section_id', 'branch_id'], 'enrollments_section_branch_fk')
                ->references(['id', 'branch_id'])->on('sections')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            Schema::table('enrollments', function (Blueprint $table) {
                $table->dropForeign(['section_id', 'branch_id']);
                $table->dropForeign(['branch_id', 'student_id']);
                $table->dropColumn('branch_id');
            });

            return;
        }

        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropForeign('enrollments_section_branch_fk');
            $table->dropForeign('enrollments_branch_student_fk');
        });

        foreach (['enrollments_section_branch_fk', 'enrollments_branch_student_fk'] as $indexName) {
            $index = DB::selectOne(
                'SELECT COUNT(*) AS aggregate FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
                ['enrollments', $indexName]
            );

            if ((int) $index->aggregate > 0) {
                $firstColumn = DB::selectOne(
                    'SELECT column_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? AND seq_in_index = 1',
                    ['enrollments', $indexName]
                );

                $shared = $firstColumn ? DB::select(
                    'SELECT COUNT(*) AS aggregate FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name <> ? AND column_name = ? AND referenced_table_name IS NOT NULL',
                    ['enrollments', $indexName, $firstColumn->column_name]
                ) : [];

                if (!$shared || (int) ($shared[0]->aggregate ?? 0) === 0) {
                    DB::statement("ALTER TABLE `enrollments` DROP INDEX `{$indexName}`");
                }
            }
        }

        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropColumn('branch_id');
        });
    }
};
