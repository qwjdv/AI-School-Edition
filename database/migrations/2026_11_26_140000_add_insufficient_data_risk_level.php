<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE student_risk_assessments MODIFY risk_level ENUM('low', 'moderate', 'high', 'critical', 'insufficient_data') NOT NULL");
    }

    public function down(): void
    {
        DB::table('student_risk_assessments')
            ->where('risk_level', 'insufficient_data')
            ->update(['risk_level' => 'low']);

        DB::statement("ALTER TABLE student_risk_assessments MODIFY risk_level ENUM('low', 'moderate', 'high', 'critical') NOT NULL");
    }
};
