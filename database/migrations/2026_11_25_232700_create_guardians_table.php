
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guardians', function (Blueprint $table) {
            $table->id();

            $table->foreignId('institution_id')
                ->constrained('institutions')
                ->restrictOnDelete();

            $table->string('full_name', 200);
            $table->string('phone', 30);

            $table->string('email', 150)->nullable();
            $table->string('national_id', 50)->nullable();

            $table->string('occupation', 150)->nullable();
            $table->text('address')->nullable();

            $table->timestamps();
            $table->softDeletes();

            // منع تكرار الرقم الوطني عند وجوده
            $table->unique(
                ['institution_id', 'national_id'],
                'guardians_institution_national_id_unique'
            );

            // فهارس البحث
            $table->index(
                ['institution_id', 'phone'],
                'guardians_institution_phone_index'
            );

            $table->index(
                ['institution_id', 'full_name'],
                'guardians_institution_name_index'
            );

            $table->index(
                ['institution_id', 'email'],
                'guardians_institution_email_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guardians');
    }
};
