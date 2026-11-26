<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->unique(['institution_id', 'id'], 'classes_institution_id_unique');
        });

        Schema::table('academic_years', function (Blueprint $table) {
            $table->unique(['institution_id', 'id'], 'academic_years_institution_id_unique');
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->unsignedBigInteger('institution_id')->nullable()->after('id');
        });

        DB::table('sections')->update([
            'institution_id' => DB::raw(
                '(SELECT institution_id FROM branches WHERE branches.id = sections.branch_id)'
            ),
        ]);

        if (DB::table('sections')->whereNull('institution_id')->exists()) {
            throw new RuntimeException('تعذر تحديد المؤسسة لبعض الشعب الدراسية.');
        }

        Schema::table('sections', function (Blueprint $table) {
            $table->unsignedBigInteger('institution_id')->nullable(false)->change();

            $table->foreign(['institution_id', 'branch_id'], 'sections_institution_branch_fk')
                ->references(['institution_id', 'id'])->on('branches')->restrictOnDelete();

            $table->foreign(['institution_id', 'class_id'], 'sections_institution_class_scope_fk')
                ->references(['institution_id', 'id'])->on('classes')->restrictOnDelete();

            $table->foreign(['institution_id', 'academic_year_id'], 'sections_institution_year_fk')
                ->references(['institution_id', 'id'])->on('academic_years')->restrictOnDelete();
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->unique(['id', 'branch_id'], 'sections_id_branch_unique');
        });

        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->unsignedBigInteger('institution_id')->nullable()->after('id');
            $table->unsignedBigInteger('branch_id')->nullable()->after('institution_id');
        });

        DB::table('teaching_assignments')->update([
            'institution_id' => DB::raw(
                '(SELECT institution_id FROM sections WHERE sections.id = teaching_assignments.section_id)'
            ),
            'branch_id' => DB::raw(
                '(SELECT branch_id FROM sections WHERE sections.id = teaching_assignments.section_id)'
            ),
        ]);

        if (DB::table('teaching_assignments')->whereNull('institution_id')->orWhereNull('branch_id')->exists()) {
            throw new RuntimeException('تعذر تحديد نطاق المؤسسة والفرع لبعض تكليفات التدريس.');
        }

        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->unsignedBigInteger('institution_id')->nullable(false)->change();
            $table->unsignedBigInteger('branch_id')->nullable(false)->change();

            $table->foreign(['institution_id', 'branch_id'], 'assignments_institution_branch_fk')
                ->references(['institution_id', 'id'])->on('branches')->restrictOnDelete();

            $table->foreign(['branch_id', 'teacher_id'], 'assignments_branch_teacher_fk')
                ->references(['branch_id', 'id'])->on('staff')->restrictOnDelete();

            // Match the candidate-key column order created in the academic integrity migration.
            $table->foreign(['subject_id', 'institution_id'], 'assignments_institution_subject_fk')
                ->references(['id', 'institution_id'])->on('subjects')->restrictOnDelete();

            $table->foreign(['institution_id', 'academic_year_id'], 'assignments_institution_year_fk')
                ->references(['institution_id', 'id'])->on('academic_years')->restrictOnDelete();

            $table->foreign(['section_id', 'branch_id'], 'assignments_section_branch_fk')
                ->references(['id', 'branch_id'])->on('sections')->restrictOnDelete();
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

            // MariaDB may retain a supporting index after the FK is removed.
            $index = DB::selectOne(
                'SELECT COUNT(*) AS aggregate FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
                [$tableName, $name]
            );

            if ((int) $index->aggregate > 0) {
                $firstColumn = DB::selectOne(
                    'SELECT column_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? AND seq_in_index = 1',
                    [$tableName, $name]
                );

                // A composite index can also support an older FK on its leading column.
                $shared = $firstColumn ? DB::select(
                    'SELECT COUNT(*) AS aggregate FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name <> ? AND column_name = ? AND referenced_table_name IS NOT NULL',
                    [$tableName, $name, $firstColumn->column_name]
                ) : [];

                if (!$shared || (int) ($shared[0]->aggregate ?? 0) === 0) {
                    $remaining = DB::selectOne(
                        'SELECT COUNT(*) AS aggregate FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
                        [$tableName, $name]
                    );

                    if ((int) $remaining->aggregate > 0) {
                        try {
                            DB::statement("ALTER TABLE `{$tableName}` DROP INDEX `{$name}`");
                        } catch (\\Illuminate\\Database\\QueryException $exception) {
                            // MariaDB may remove a redundant FK index automatically.
                            if (!str_contains($exception->getMessage(), '1091')) {
                                throw $exception;
                            }
                        }
                    }
                } else {
                    // Move the FK support to a separate index, freeing this FK's name.
                    $columns = DB::select(
                        'SELECT column_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? ORDER BY seq_in_index',
                        [$tableName, $name]
                    );
                    $supportName = substr($name, 0, 40).'_legacy_support';
                    $support = DB::selectOne(
                        'SELECT COUNT(*) AS aggregate FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
                        [$tableName, $supportName]
                    );

                    if ((int) $support->aggregate === 0 && $columns) {
                        $columnList = implode(', ', array_map(
                            fn ($column) => '`'.str_replace('`', '``', $column->column_name).'`',
                            $columns
                        ));
                        DB::statement("ALTER TABLE `{$tableName}` ADD INDEX `{$supportName}` ({$columnList})");
                    }

                    $remaining = DB::selectOne(
                        'SELECT COUNT(*) AS aggregate FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
                        [$tableName, $name]
                    );

                    if ((int) $remaining->aggregate > 0) {
                        try {
                            DB::statement("ALTER TABLE `{$tableName}` DROP INDEX `{$name}`");
                        } catch (\\Illuminate\\Database\\QueryException $exception) {
                            // MariaDB may remove a redundant FK index automatically.
                            if (!str_contains($exception->getMessage(), '1091')) {
                                throw $exception;
                            }
                        }
                    }
                }
            }
        };

        Schema::table('teaching_assignments', function (Blueprint $table) use ($dropForeign) {
            $dropForeign($table, 'teaching_assignments', 'assignments_section_branch_fk', ['section_id', 'branch_id']);
            $dropForeign($table, 'teaching_assignments', 'assignments_institution_year_fk', ['institution_id', 'academic_year_id']);
            $dropForeign($table, 'teaching_assignments', 'assignments_institution_subject_fk', ['subject_id', 'institution_id']);
            $dropForeign($table, 'teaching_assignments', 'assignments_branch_teacher_fk', ['branch_id', 'teacher_id']);
            $dropForeign($table, 'teaching_assignments', 'assignments_institution_branch_fk', ['institution_id', 'branch_id']);
            $table->dropColumn(['institution_id', 'branch_id']);
        });

        Schema::table('sections', function (Blueprint $table) use ($dropForeign) {
            $dropForeign($table, 'sections', 'sections_institution_year_fk', ['institution_id', 'academic_year_id']);
            $dropForeign($table, 'sections', 'sections_institution_class_scope_fk', ['institution_id', 'class_id']);
            $dropForeign($table, 'sections', 'sections_institution_branch_fk', ['institution_id', 'branch_id']);
            $table->dropColumn('institution_id');
            $table->dropUnique('sections_id_branch_unique');
        });

        Schema::table('academic_years', function (Blueprint $table) use ($dropForeign) {
            $table->dropUnique('academic_years_institution_id_unique');
        });

        Schema::table('classes', function (Blueprint $table) use ($dropForeign) {
            $table->dropUnique('classes_institution_id_unique');
        });
    }
};
