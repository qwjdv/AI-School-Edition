
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollment_transfers', function (Blueprint $table) {
            $table->id();

            $table->foreignId('enrollment_id')
                ->constrained('enrollments')
                ->restrictOnDelete();

            $table->foreignId('from_section_id')
                ->constrained('sections')
                ->restrictOnDelete();

            $table->foreignId('to_section_id')
                ->constrained('sections')
                ->restrictOnDelete();

            $table->foreignId('transferred_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->date('transfer_date');

            $table->string('reason', 500)->nullable();

            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(
                ['enrollment_id', 'transfer_date'],
                'enrollment_transfers_enrollment_date_index'
            );

            $table->index(
                ['from_section_id', 'to_section_id'],
                'enrollment_transfers_sections_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_transfers');
    }
};
