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
        $dropForeign = function (Blueprint $table, string $name, array $columns): void {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->dropForeign($columns);
                return;
            }

            $table->dropForeign($name);
        };

        Schema::table('guardian_student', function (Blueprint $table) use ($dropForeign) {
            $dropForeign($table, 'guardian_student_institution_guardian_fk', ['institution_id', 'guardian_id']);
            $dropForeign($table, 'guardian_student_institution_student_fk', ['institution_id', 'student_id']);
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
