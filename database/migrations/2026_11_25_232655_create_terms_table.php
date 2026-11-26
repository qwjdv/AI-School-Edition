
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terms', function (Blueprint $table) {
            $table->id();

            $table->foreignId('academic_year_id')
                ->constrained('academic_years')
                ->restrictOnDelete();

            $table->string('name', 100);
            $table->unsignedTinyInteger('term_number');

            $table->date('start_date');
            $table->date('end_date');

            $table->boolean('is_current')->default(false);

            $table->enum('status', [
                'planned',
                'active',
                'completed'
            ])->default('planned');

            // منع وجود أكثر من فصل حالي داخل السنة نفسها
            $table->unsignedBigInteger('current_academic_year_key')
                ->storedAs(
                    'CASE WHEN is_current = 1 THEN academic_year_id ELSE NULL END'
                );

            $table->timestamps();

            $table->unique(
                ['academic_year_id', 'term_number'],
                'terms_year_number_unique'
            );

            $table->unique(
                'current_academic_year_key',
                'terms_current_year_unique'
            );

            $table->index(
                ['academic_year_id', 'status'],
                'terms_year_status_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terms');
    }
};
