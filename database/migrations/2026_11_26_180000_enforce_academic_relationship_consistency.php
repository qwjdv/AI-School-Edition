<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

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
        Schema::table('exams', function (Blueprint $table) {
            $table->dropForeign('exams_subject_institution_fk');
            $table->dropForeign('exams_term_year_fk');
            $table->dropForeign('exams_year_institution_fk');
            $table->dropForeign('exams_section_year_fk');
        });

        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->dropForeign('teaching_assignments_section_year_fk');
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropForeign('enrollments_section_year_fk');
        });

        Schema::table('subjects', function (Blueprint $table) {
            $table->dropUnique('subjects_id_institution_unique');
        });

        Schema::table('terms', function (Blueprint $table) {
            $table->dropUnique('terms_id_year_unique');
        });

        Schema::table('academic_years', function (Blueprint $table) {
            $table->dropUnique('academic_years_id_institution_unique');
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->dropUnique('sections_id_year_unique');
        });
    }
};
