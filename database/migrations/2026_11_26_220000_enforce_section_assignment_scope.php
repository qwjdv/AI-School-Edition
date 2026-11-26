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

        Schema::table('branches', function (Blueprint $table) {
            $table->unique(['institution_id', 'id'], 'branches_institution_id_unique');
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

            $table->foreign(['institution_id', 'class_id'], 'sections_institution_class_fk')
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

            $table->foreign(['institution_id', 'subject_id'], 'assignments_institution_subject_fk')
                ->references(['institution_id', 'id'])->on('subjects')->restrictOnDelete();

            $table->foreign(['institution_id', 'academic_year_id'], 'assignments_institution_year_fk')
                ->references(['institution_id', 'id'])->on('academic_years')->restrictOnDelete();

            $table->foreign(['section_id', 'branch_id'], 'assignments_section_branch_fk')
                ->references(['id', 'branch_id'])->on('sections')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->dropForeign('assignments_section_branch_fk');
            $table->dropForeign('assignments_institution_year_fk');
            $table->dropForeign('assignments_institution_subject_fk');
            $table->dropForeign('assignments_branch_teacher_fk');
            $table->dropForeign('assignments_institution_branch_fk');
            $table->dropColumn(['institution_id', 'branch_id']);
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->dropForeign('sections_institution_year_fk');
            $table->dropForeign('sections_institution_class_fk');
            $table->dropForeign('sections_institution_branch_fk');
            $table->dropColumn('institution_id');
            $table->dropUnique('sections_id_branch_unique');
        });

        Schema::table('academic_years', function (Blueprint $table) {
            $table->dropUnique('academic_years_institution_id_unique');
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->dropUnique('branches_institution_id_unique');
        });

        Schema::table('classes', function (Blueprint $table) {
            $table->dropUnique('classes_institution_id_unique');
        });
    }
};
