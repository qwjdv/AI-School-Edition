<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function riskLevels(bool $includeInsufficientData = true): array
    {
        return $includeInsufficientData
            ? ['low', 'moderate', 'high', 'critical', 'insufficient_data']
            : ['low', 'moderate', 'high', 'critical'];
    }

    public function up(): void
    {
        Schema::table('student_risk_assessments', function (Blueprint $table) {
            $table->enum('risk_level', $this->riskLevels())->change();
        });
    }

    public function down(): void
    {
        if (DB::table('student_risk_assessments')
            ->where('risk_level', 'insufficient_data')
            ->exists()) {
            throw new RuntimeException('لا يمكن حذف مستوى نقص البيانات مع وجود تقييمات تستخدمه؛ عالج السجلات قبل التراجع.');
        }

        Schema::table('student_risk_assessments', function (Blueprint $table) {
            $table->enum('risk_level', $this->riskLevels(false))->change();
        });
    }
};
