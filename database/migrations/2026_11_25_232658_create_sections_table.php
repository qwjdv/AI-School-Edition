
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sections', function (Blueprint $table) {
            $table->id();

            $table->foreignId('branch_id')
                ->constrained('branches')
                ->restrictOnDelete();

            $table->foreignId('class_id')
                ->constrained('classes')
                ->restrictOnDelete();

            $table->foreignId('academic_year_id')
                ->constrained('academic_years')
                ->restrictOnDelete();

            $table->string('name', 100);

            $table->unsignedSmallInteger('capacity')->default(30);

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            // منع تكرار الشعبة داخل الفرع والصف والسنة نفسها
            $table->unique(
                ['branch_id', 'class_id', 'academic_year_id', 'name'],
                'sections_branch_class_year_name_unique'
            );

            // تحسين البحث حسب الفرع والسنة
            $table->index(
                ['branch_id', 'academic_year_id'],
                'sections_branch_year_index'
            );

            // تحسين البحث عن الشعب النشطة
            $table->index(
                ['branch_id', 'is_active'],
                'sections_branch_active_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sections');
    }
};
