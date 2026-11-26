
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();

            // اسم الدور
            $table->string('name', 100);

            // رمز الدور للاستخدام البرمجي
            $table->string('slug', 100)->unique();

            // نطاق الدور: النظام أو المؤسسة أو الفرع
            $table->enum('scope', [
                'platform',
                'institution',
                'branch'
            ]);

            // وصف الدور
            $table->text('description')->nullable();

            // حالة الدور
            $table->boolean('is_active')->default(true);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
