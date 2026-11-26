
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_years', function (Blueprint $table) {
            $table->id();

            $table->foreignId('institution_id')
                ->constrained('institutions')
                ->restrictOnDelete();

            $table->string('name', 100);

            $table->date('start_date');
            $table->date('end_date');

            $table->boolean('is_current')->default(false);

            $table->enum('status', [
                'planned',
                'active',
                'completed'
            ])->default('planned');

            // منع وجود أكثر من سنة حالية للمؤسسة
            $table->unsignedBigInteger('current_institution_key')
                ->storedAs(
                    'CASE WHEN is_current = 1 THEN institution_id ELSE NULL END'
                );

            $table->timestamps();

            $table->unique(
                ['institution_id', 'name'],
                'academic_years_institution_name_unique'
            );

            $table->unique(
                'current_institution_key',
                'academic_years_current_institution_unique'
            );

            $table->index(
                ['institution_id', 'status'],
                'academic_years_institution_status_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_years');
    }
};
