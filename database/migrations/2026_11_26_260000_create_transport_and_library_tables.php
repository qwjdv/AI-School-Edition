<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transport_routes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('name', 150);
            $table->string('code', 50);
            $table->enum('direction', ['to_school', 'from_school', 'round_trip'])->default('round_trip');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'code'], 'transport_routes_branch_code_unique');
            $table->unique(['id', 'branch_id'], 'transport_routes_id_branch_unique');
            $table->foreign(['institution_id', 'branch_id'], 'transport_routes_branch_scope_fk')
                ->references(['institution_id', 'id'])->on('branches')->restrictOnDelete();
        });

        Schema::create('transport_vehicles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('driver_id')->nullable();
            $table->string('plate_number', 50);
            $table->string('vehicle_type', 80)->nullable();
            $table->unsignedSmallInteger('capacity');
            $table->enum('status', ['active', 'maintenance', 'inactive'])->default('active');
            $table->timestamps();

            $table->unique(['branch_id', 'plate_number'], 'transport_vehicles_branch_plate_unique');
            $table->unique(['id', 'branch_id'], 'transport_vehicles_id_branch_unique');
            $table->foreign(['institution_id', 'branch_id'], 'transport_vehicles_branch_scope_fk')
                ->references(['institution_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['branch_id', 'driver_id'], 'transport_vehicles_driver_branch_fk')
                ->references(['branch_id', 'id'])->on('staff')->restrictOnDelete();
        });

        Schema::create('transport_route_stops', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('route_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('name', 150);
            $table->unsignedSmallInteger('sequence');
            $table->time('pickup_time')->nullable();
            $table->timestamps();

            $table->unique(['route_id', 'sequence'], 'transport_stops_route_sequence_unique');
            $table->unique(['id', 'route_id'], 'transport_stops_id_route_unique');
            $table->foreign(['route_id', 'branch_id'], 'transport_stops_route_branch_fk')
                ->references(['id', 'branch_id'])->on('transport_routes')->cascadeOnDelete();
        });

        Schema::create('student_transport_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('academic_year_id');
            $table->unsignedBigInteger('route_id');
            $table->unsignedBigInteger('vehicle_id')->nullable();
            $table->unsignedBigInteger('stop_id')->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();

            $table->unique(['enrollment_id', 'academic_year_id'], 'transport_assignment_enrollment_year_unique');
            $table->foreign(['enrollment_id', 'branch_id', 'academic_year_id'], 'transport_assignment_enrollment_scope_fk')
                ->references(['id', 'branch_id', 'academic_year_id'])->on('enrollments')->restrictOnDelete();
            $table->foreign(['route_id', 'branch_id'], 'transport_assignment_route_branch_fk')
                ->references(['id', 'branch_id'])->on('transport_routes')->restrictOnDelete();
            $table->foreign(['vehicle_id', 'branch_id'], 'transport_assignment_vehicle_branch_fk')
                ->references(['id', 'branch_id'])->on('transport_vehicles')->restrictOnDelete();
            $table->foreign(['stop_id', 'route_id'], 'transport_assignment_stop_route_fk')
                ->references(['id', 'route_id'])->on('transport_route_stops')->restrictOnDelete();
            $table->index(['branch_id', 'status'], 'transport_assignment_branch_status_index');
        });

        Schema::create('library_books', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->string('isbn', 30)->nullable();
            $table->string('title', 255);
            $table->string('author', 180)->nullable();
            $table->string('publisher', 180)->nullable();
            $table->unsignedSmallInteger('publication_year')->nullable();
            $table->string('category', 100)->nullable();
            $table->timestamps();

            $table->unique(['institution_id', 'isbn'], 'library_books_institution_isbn_unique');
            $table->unique(['id', 'institution_id'], 'library_books_id_institution_unique');
            $table->foreign('institution_id')->references('id')->on('institutions')->restrictOnDelete();
        });

        Schema::create('library_book_copies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('book_id');
            $table->string('barcode', 80);
            $table->enum('status', ['available', 'loaned', 'lost', 'damaged'])->default('available');
            $table->timestamps();

            $table->unique(['branch_id', 'barcode'], 'library_copies_branch_barcode_unique');
            $table->unique(['id', 'branch_id'], 'library_copies_id_branch_unique');
            $table->foreign(['institution_id', 'branch_id'], 'library_copies_branch_scope_fk')
                ->references(['institution_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['book_id', 'institution_id'], 'library_copies_book_institution_fk')
                ->references(['id', 'institution_id'])->on('library_books')->restrictOnDelete();
        });

        Schema::create('library_loans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('academic_year_id');
            $table->unsignedBigInteger('copy_id');
            $table->date('loan_date');
            $table->date('due_date');
            $table->date('returned_at')->nullable();
            $table->enum('status', ['borrowed', 'returned', 'lost'])->default('borrowed');
            $table->timestamps();

            $table->foreign(['enrollment_id', 'branch_id', 'academic_year_id'], 'library_loan_enrollment_scope_fk')
                ->references(['id', 'branch_id', 'academic_year_id'])->on('enrollments')->restrictOnDelete();
            $table->foreign(['copy_id', 'branch_id'], 'library_loan_copy_branch_fk')
                ->references(['id', 'branch_id'])->on('library_book_copies')->restrictOnDelete();
            $table->index(['enrollment_id', 'status'], 'library_loan_enrollment_status_index');
            $table->index(['copy_id', 'status'], 'library_loan_copy_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('library_loans');
        Schema::dropIfExists('library_book_copies');
        Schema::dropIfExists('library_books');
        Schema::dropIfExists('student_transport_assignments');
        Schema::dropIfExists('transport_route_stops');
        Schema::dropIfExists('transport_vehicles');
        Schema::dropIfExists('transport_routes');
    }
};
