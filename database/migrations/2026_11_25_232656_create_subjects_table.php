
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();

            $table->foreignId('institution_id')
                ->constrained('institutions')
                ->restrictOnDelete();

            $table->string('name', 150);
            $table->string('code', 50);

            $table->enum('type', [
                'compulsory',
                'elective'
            ])->default('compulsory');

            $table->text('description')->nullable();

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->unique(
                ['institution_id', 'code'],
                'subjects_institution_code_unique'
            );

            $table->index(
                ['institution_id', 'is_active'],
                'subjects_institution_active_index'
            );

            $table->index(
                ['institution_id', 'type'],
                'subjects_institution_type_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subjects');
    }
};
