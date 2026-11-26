<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->unique(['institution_id', 'id'], 'students_institution_id_unique');
        });

        Schema::table('guardians', function (Blueprint $table) {
            $table->unique(['institution_id', 'id'], 'guardians_institution_id_unique');
        });

        Schema::table('guardian_student', function (Blueprint $table) {
            $table->unsignedBigInteger('institution_id')->nullable()->after('id');
        });

        DB::table('guardian_student')->update([
            'institution_id' => DB::raw(
                '(SELECT institution_id FROM students WHERE students.id = guardian_student.student_id)'
            ),
        ]);

        if (DB::table('guardian_student')->whereNull('institution_id')->exists()) {
            throw new RuntimeException('تعذر تحديد المؤسسة لبعض روابط أولياء الأمور والطلاب.');
        }

        Schema::table('guardian_student', function (Blueprint $table) {
            $table->unsignedBigInteger('institution_id')->nullable(false)->change();

            $table->foreign(
                ['institution_id', 'student_id'],
                'guardian_student_institution_student_fk'
            )->references(['institution_id', 'id'])->on('students')->cascadeOnDelete();

            $table->foreign(
                ['institution_id', 'guardian_id'],
                'guardian_student_institution_guardian_fk'
            )->references(['institution_id', 'id'])->on('guardians')->cascadeOnDelete();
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

        Schema::table('guardian_student', function (Blueprint $table) use ($dropForeign) {
            $dropForeign($table, 'guardian_student', 'guardian_student_institution_guardian_fk', ['institution_id', 'guardian_id']);
            $dropForeign($table, 'guardian_student', 'guardian_student_institution_student_fk', ['institution_id', 'student_id']);
            $table->dropColumn('institution_id');
        });

        Schema::table('guardians', function (Blueprint $table) use ($dropForeign) {
            $table->dropUnique('guardians_institution_id_unique');
        });

        Schema::table('students', function (Blueprint $table) use ($dropForeign) {
            $table->dropUnique('students_institution_id_unique');
        });
    }
};
