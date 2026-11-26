
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();

            // اسم الصلاحية
            $table->string('name', 100);

            // رمز الصلاحية البرمجي
            $table->string('slug', 150)->unique();

            // وصف الصلاحية
            $table->text('description')->nullable();

            // تصنيف الصلاحية
            $table->string('module', 100);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permissions');
    }
};
