
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();

            // المؤسسة التي يتبع لها الفرع
            $table->foreignId('institution_id')
                  ->constrained('institutions')
                  ->restrictOnDelete();

            // بيانات الفرع
            $table->string('name', 150);
            $table->string('code', 50);
            $table->string('address')->nullable();
            $table->string('phone', 30)->nullable();

            // حالة الفرع
            $table->enum('status', ['active', 'inactive'])
                  ->default('active');

            // منع تكرار رمز الفرع داخل المؤسسة نفسها
            $table->unique(
                ['institution_id', 'code'],
                'branches_institution_code_unique'
            );

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
