<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Composite candidate keys let the database enforce matching academic scopes.
        Schema::table('sections', function (Blueprint $table) {
            $table->unique(['id', 'academic_year_id'], 'sections_id_year_unique');
        });

        Schema::table('academic_years', function (Blueprint $table) {
            $table->unique(['id', 'institution_id'], 'academic_years_id_institution_unique');
        });

        Schema::table('terms', function (Blueprint $table) {
            $table->unique(['id', 'academic_year_id'], 'terms_id_year_unique');
        });

        Schema::table('subjects', function (Blueprint $table) {
            $table->unique(['id', 'institution_id'], 'subjects_id_institution_unique');
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->foreign(['section_id', 'academic_year_id'], 'enrollments_section_year_fk')
                ->references(['id', 'academic_year_id'])
                ->on('sections')
                ->restrictOnDelete();
        });

        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->foreign(['section_id', 'academic_year_id'], 'teaching_assignments_section_year_fk')
                ->references(['id', 'academic_year_id'])
                ->on('sections')
                ->restrictOnDelete();
        });

        Schema::table('exams', function (Blueprint $table) {
            $table->foreign(['section_id', 'academic_year_id'], 'exams_section_year_fk')
                ->references(['id', 'academic_year_id'])
                ->on('sections')
                ->restrictOnDelete();

            $table->foreign(['academic_year_id', 'institution_id'], 'exams_year_institution_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_years')
                ->restrictOnDelete();

            $table->foreign(['term_id', 'academic_year_id'], 'exams_term_year_fk')
                ->references(['id', 'academic_year_id'])
                ->on('terms')
                ->restrictOnDelete();

            $table->foreign(['subject_id', 'institution_id'], 'exams_subject_institution_fk')
                ->references(['id', 'institution_id'])
                ->on('subjects')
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

                // Keep the index if another FK still relies on its leading column.
                $shared = $firstColumn ? DB::select(
                    'SELECT COUNT(*) AS aggregate FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name <> ? AND column_name = ? AND referenced_table_name IS NOT NULL',
                    [$tableName, $name, $firstColumn->column_name]
                ) : [];

                if (!$shared || (int) ($shared[0]->aggregate ?? 0) === 0) {
                    DB::statement("ALTER TABLE `{$tableName}` DROP INDEX `{$name}`");
                }
            }
        };

        Schema::table('exams', function (Blueprint $table) use ($dropForeign) {
            $dropForeign($table, 'exams', 'exams_subject_institution_fk', ['subject_id', 'institution_id']);
            $dropForeign($table, 'exams', 'exams_term_year_fk', ['term_id', 'academic_year_id']);
            $dropForeign($table, 'exams', 'exams_year_institution_fk', ['academic_year_id', 'institution_id']);
            $dropForeign($table, 'exams', 'exams_section_year_fk', ['section_id', 'academic_year_id']);
        });

        Schema::table('teaching_assignments', function (Blueprint $table) use ($dropForeign) {
            $dropForeign($table, 'teaching_assignments', 'teaching_assignments_section_year_fk', ['section_id', 'academic_year_id']);
        });

        Schema::table('enrollments', function (Blueprint $table) use ($dropForeign) {
            $dropForeign($table, 'enrollments', 'enrollments_section_year_fk', ['section_id', 'academic_year_id']);
        });

        Schema::table('subjects', function (Blueprint $table) use ($dropForeign) {
            $table->dropUnique('subjects_id_institution_unique');
        });

        Schema::table('terms', function (Blueprint $table) use ($dropForeign) {
            $table->dropUnique('terms_id_year_unique');
        });

        Schema::table('academic_years', function (Blueprint $table) use ($dropForeign) {
            $table->dropUnique('academic_years_id_institution_unique');
        });

        Schema::table('sections', function (Blueprint $table) use ($dropForeign) {
            $table->dropUnique('sections_id_year_unique');
        });
    }
};
