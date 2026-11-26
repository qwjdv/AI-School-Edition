<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicateTransportAssignments = DB::table('student_transport_assignments')
            ->select('enrollment_id')
            ->where('status', 'active')
            ->groupBy('enrollment_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicateTransportAssignments) {
            throw new RuntimeException('يوجد أكثر من تكليف نقل نشط لبعض تسجيلات الطلاب؛ عالج التكرار قبل تطبيق الترحيل.');
        }

        $duplicateBorrowedCopies = DB::table('library_loans')
            ->select('copy_id')
            ->where('status', 'borrowed')
            ->groupBy('copy_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicateBorrowedCopies) {
            throw new RuntimeException('توجد نسخ كتب مُعارة لأكثر من طالب في الوقت نفسه؛ عالج التكرار قبل تطبيق الترحيل.');
        }

        Schema::table('student_transport_assignments', function (Blueprint $table) {
            $table->unsignedBigInteger('active_enrollment_id')
                ->nullable()
                ->storedAs("CASE WHEN status = 'active' THEN enrollment_id ELSE NULL END");

            $table->unique('active_enrollment_id', 'transport_assignment_one_active_per_enrollment_unique');
        });

        Schema::table('library_loans', function (Blueprint $table) {
            $table->unsignedBigInteger('active_copy_id')
                ->nullable()
                ->storedAs("CASE WHEN status = 'borrowed' THEN copy_id ELSE NULL END");

            $table->unique('active_copy_id', 'library_loan_one_active_per_copy_unique');
        });
    }

    public function down(): void
    {
        Schema::table('library_loans', function (Blueprint $table) {
            $table->dropUnique('library_loan_one_active_per_copy_unique');
            $table->dropColumn('active_copy_id');
        });

        Schema::table('student_transport_assignments', function (Blueprint $table) {
            $table->dropUnique('transport_assignment_one_active_per_enrollment_unique');
            $table->dropColumn('active_enrollment_id');
        });
    }
};
