
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classes', function (Blueprint $table) {
            $table->id();

            $table->foreignId('institution_id')
                ->constrained('institutions')
                ->restrictOnDelete();

            $table->string('name', 100);
            $table->string('code', 50);

            $table->unsignedTinyInteger('level_order')->nullable();

            $table->text('description')->nullable();

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            // منع تكرار رمز الصف داخل المؤسسة
            $table->unique(
                ['institution_id', 'code'],
                'classes_institution_code_unique'
            );

            // تحسين البحث والترتيب
            $table->index(
                ['institution_id', 'level_order'],
                'classes_institution_level_index'
            );

            $table->index(
                ['institution_id', 'is_active'],
                'classes_institution_active_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classes');
    }
};
