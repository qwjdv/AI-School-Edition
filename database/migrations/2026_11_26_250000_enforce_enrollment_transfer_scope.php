<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->unique(['id', 'branch_id', 'academic_year_id'], 'enrollments_id_branch_year_unique');
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->unique(['id', 'academic_year_id'], 'sections_id_year_unique');
        });

        Schema::table('enrollment_transfers', function (Blueprint $table) {
            $table->unsignedBigInteger('branch_id')->nullable()->after('enrollment_id');
            $table->unsignedBigInteger('academic_year_id')->nullable()->after('branch_id');
        });

        DB::table('enrollment_transfers')->update([
            'branch_id' => DB::raw('(SELECT branch_id FROM enrollments WHERE enrollments.id = enrollment_transfers.enrollment_id)'),
            'academic_year_id' => DB::raw('(SELECT academic_year_id FROM enrollments WHERE enrollments.id = enrollment_transfers.enrollment_id)'),
        ]);

        $invalid = DB::table('enrollment_transfers as t')
            ->join('enrollments as e', 'e.id', '=', 't.enrollment_id')
            ->join('sections as f', 'f.id', '=', 't.from_section_id')
            ->join('sections as s', 's.id', '=', 't.to_section_id')
            ->where(function ($query) {
                $query->whereColumn('f.branch_id', '!=', 'e.branch_id')
                    ->orWhereColumn('s.branch_id', '!=', 'e.branch_id')
                    ->orWhereColumn('f.academic_year_id', '!=', 'e.academic_year_id')
                    ->orWhereColumn('s.academic_year_id', '!=', 'e.academic_year_id');
            })->exists();

        if ($invalid) {
            throw new RuntimeException('توجد انتقالات لا تتطابق شعبها مع فرع التسجيل وسنته الدراسية.');
        }

        Schema::table('enrollment_transfers', function (Blueprint $table) {
            $table->unsignedBigInteger('branch_id')->nullable(false)->change();
            $table->unsignedBigInteger('academic_year_id')->nullable(false)->change();

            $table->foreign(['enrollment_id', 'branch_id', 'academic_year_id'], 'transfers_enrollment_scope_fk')
                ->references(['id', 'branch_id', 'academic_year_id'])->on('enrollments')->restrictOnDelete();

            $table->foreign(['from_section_id', 'branch_id'], 'transfers_from_branch_fk')
                ->references(['id', 'branch_id'])->on('sections')->restrictOnDelete();
            $table->foreign(['to_section_id', 'branch_id'], 'transfers_to_branch_fk')
                ->references(['id', 'branch_id'])->on('sections')->restrictOnDelete();

            $table->foreign(['from_section_id', 'academic_year_id'], 'transfers_from_year_fk')
                ->references(['id', 'academic_year_id'])->on('sections')->restrictOnDelete();
            $table->foreign(['to_section_id', 'academic_year_id'], 'transfers_to_year_fk')
                ->references(['id', 'academic_year_id'])->on('sections')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        $foreignKeys = [
            'transfers_to_year_fk' => ['to_section_id', 'academic_year_id'],
            'transfers_from_year_fk' => ['from_section_id', 'academic_year_id'],
            'transfers_to_branch_fk' => ['to_section_id', 'branch_id'],
            'transfers_from_branch_fk' => ['from_section_id', 'branch_id'],
            'transfers_enrollment_scope_fk' => ['enrollment_id', 'branch_id', 'academic_year_id'],
        ];

        Schema::table('enrollment_transfers', function (Blueprint $table) use ($foreignKeys) {
            foreach ($foreignKeys as $name => $columns) {
                if (DB::connection()->getDriverName() === 'sqlite') {
                    $table->dropForeign($columns);
                } else {
                    $table->dropForeign($name);
                }
            }
            $table->dropColumn(['branch_id', 'academic_year_id']);
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->dropUnique('sections_id_year_unique');
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropUnique('enrollments_id_branch_year_unique');
        });
    }
};
