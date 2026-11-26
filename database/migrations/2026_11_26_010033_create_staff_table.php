
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff', function (Blueprint $table) {
            $table->id();

            $table->foreignId('institution_id')
                ->constrained('institutions')
                ->restrictOnDelete();

            $table->foreignId('branch_id')
                ->constrained('branches')
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->nullable()
                ->unique()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('job_title', 150);
            $table->date('hire_date')->nullable();

            $table->enum('employment_status', [
                'active',
                'inactive',
                'suspended',
            ])->default('active');

            $table->text('notes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(
                ['institution_id', 'employment_status'],
                'staff_institution_status_index'
            );

            $table->index(
                ['branch_id', 'employment_status'],
                'staff_branch_status_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff');
    }
};
