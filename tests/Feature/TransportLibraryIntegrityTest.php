<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\LibraryBookCopy;
use App\Models\LibraryLoan;
use App\Models\Staff;
use App\Models\StudentTransportAssignment;
use App\Models\TransportRoute;
use App\Models\TransportVehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TransportLibraryIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_transport_assignment_requires_active_route_and_available_vehicle_capacity(): void
    {
        $scope = $this->school();
        $secondEnrollment = $this->enrollment($scope);

        StudentTransportAssignment::create([
            'enrollment_id' => $scope['enrollment'],
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'route_id' => $scope['route'],
            'vehicle_id' => $scope['vehicle'],
            'stop_id' => $scope['stop'],
            'start_date' => '2026-09-01',
            'status' => 'active',
        ]);

        $this->expectException(ValidationException::class);
        StudentTransportAssignment::create([
            'enrollment_id' => $secondEnrollment,
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'route_id' => $scope['route'],
            'vehicle_id' => $scope['vehicle'],
            'stop_id' => $scope['stop'],
            'start_date' => '2026-09-02',
            'status' => 'active',
        ]);
    }

    public function test_inactive_transport_history_must_still_fit_academic_year_dates(): void
    {
        $scope = $this->school();

        $this->expectException(ValidationException::class);
        StudentTransportAssignment::create([
            'enrollment_id' => $scope['enrollment'],
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'route_id' => $scope['route'],
            'vehicle_id' => null,
            'start_date' => '2027-07-01',
            'status' => 'inactive',
        ]);
    }

    public function test_transport_assignment_rejects_inactive_route_and_vehicle(): void
    {
        $scope = $this->school();
        DB::table('transport_routes')->where('id', $scope['route'])->update(['is_active' => false]);

        try {
            StudentTransportAssignment::create([
                'enrollment_id' => $scope['enrollment'],
                'branch_id' => $scope['branch'],
                'academic_year_id' => $scope['year'],
                'route_id' => $scope['route'],
                'vehicle_id' => $scope['vehicle'],
                'start_date' => '2026-09-01',
                'status' => 'active',
            ]);
            self::fail('يجب رفض المسار غير النشط.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('student_transport_assignments', 0);
        }

        DB::table('transport_routes')->where('id', $scope['route'])->update(['is_active' => true]);
        DB::table('transport_vehicles')->where('id', $scope['vehicle'])->update(['status' => 'maintenance']);

        $this->expectException(ValidationException::class);
        StudentTransportAssignment::create([
            'enrollment_id' => $scope['enrollment'],
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'route_id' => $scope['route'],
            'vehicle_id' => $scope['vehicle'],
            'start_date' => '2026-09-01',
            'status' => 'active',
        ]);
    }

    public function test_vehicle_cannot_be_deactivated_or_reduced_below_active_assignments(): void
    {
        $scope = $this->school();
        StudentTransportAssignment::create([
            'enrollment_id' => $scope['enrollment'],
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'route_id' => $scope['route'],
            'vehicle_id' => $scope['vehicle'],
            'start_date' => '2026-09-01',
            'status' => 'active',
        ]);

        $vehicle = TransportVehicle::query()->findOrFail($scope['vehicle']);

        try {
            $vehicle->update(['status' => 'maintenance']);
            self::fail('يجب منع تعطيل مركبة لديها تكليفات نشطة.');
        } catch (ValidationException) {
            self::assertSame('active', $vehicle->fresh()->status);
        }

        try {
            $vehicle->update(['capacity' => 0]);
            self::fail('يجب منع سعة مركبة تساوي صفرًا.');
        } catch (ValidationException) {
            self::assertSame(1, (int) $vehicle->fresh()->capacity);
        }
    }

    public function test_active_vehicle_requires_an_active_driver(): void
    {
        $scope = $this->school();
        $driver = Staff::create([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'job_title' => 'Bus Driver',
            'employment_status' => 'inactive',
        ]);

        $this->expectException(ValidationException::class);

        TransportVehicle::create([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'driver_id' => $driver->id,
            'plate_number' => 'INACTIVE-DRIVER-'.uniqid(),
            'capacity' => 20,
        ]);
    }

    public function test_driver_cannot_be_deactivated_or_deleted_while_assigned_to_an_active_vehicle(): void
    {
        $scope = $this->school();
        $driver = Staff::create([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'job_title' => 'Bus Driver',
            'employment_status' => 'active',
        ]);
        TransportVehicle::create([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'driver_id' => $driver->id,
            'plate_number' => 'ACTIVE-DRIVER-'.uniqid(),
            'capacity' => 20,
            'status' => 'active',
        ]);

        try {
            $driver->update(['employment_status' => 'suspended']);
            self::fail('يجب منع تعطيل سائق مركبة نشطة.');
        } catch (ValidationException) {
            self::assertSame('active', $driver->fresh()->employment_status);
        }

        try {
            $driver->delete();
            self::fail('يجب منع حذف سائق مركبة نشطة.');
        } catch (ValidationException) {
            self::assertNotSoftDeleted('staff', ['id' => $driver->id]);
        }
    }

    public function test_active_transport_assignment_requires_an_active_enrollment(): void
    {
        $scope = $this->school();
        DB::table('enrollments')
            ->where('id', $scope['enrollment'])
            ->update(['status' => 'completed']);

        $this->expectException(ValidationException::class);

        StudentTransportAssignment::create([
            'enrollment_id' => $scope['enrollment'],
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'route_id' => $scope['route'],
            'vehicle_id' => $scope['vehicle'],
            'start_date' => '2026-09-01',
        ]);
    }

    public function test_enrollment_cannot_be_completed_until_active_transport_is_inactivated(): void
    {
        $scope = $this->school();
        $assignment = StudentTransportAssignment::create([
            'enrollment_id' => $scope['enrollment'],
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'route_id' => $scope['route'],
            'vehicle_id' => $scope['vehicle'],
            'start_date' => '2026-09-01',
            'status' => 'active',
        ]);
        $enrollment = Enrollment::query()->findOrFail($scope['enrollment']);

        try {
            $enrollment->update(['status' => 'completed']);
            self::fail('يجب منع إنهاء التسجيل ما دام تكليف النقل نشطاً.');
        } catch (ValidationException) {
            self::assertSame('active', $enrollment->fresh()->status);
        }

        $assignment->update(['status' => 'inactive']);
        $enrollment->update(['status' => 'completed']);

        self::assertSame('completed', $enrollment->fresh()->status);
    }

    public function test_transport_assignment_identity_cannot_be_reassigned(): void
    {
        $scope = $this->school();
        $assignment = StudentTransportAssignment::create([
            'enrollment_id' => $scope['enrollment'],
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'route_id' => $scope['route'],
            'vehicle_id' => $scope['vehicle'],
            'stop_id' => $scope['stop'],
            'start_date' => '2026-09-01',
            'status' => 'active',
        ]);
        $secondEnrollment = $this->enrollment($scope);

        try {
            $assignment->enrollment_id = $secondEnrollment;
            $assignment->save();
            self::fail('يجب منع نقل سجل تكليف النقل إلى تسجيل طالب آخر.');
        } catch (ValidationException) {
            self::assertSame($scope['enrollment'], (int) $assignment->fresh()->enrollment_id);
        }

        $otherRoute = DB::table('transport_routes')->insertGetId([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'name' => 'Other Route',
            'code' => 'R-'.uniqid(),
            'direction' => 'round_trip',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            DB::table('student_transport_assignments')
                ->where('id', $assignment->id)
                ->update(['route_id' => $otherRoute]);
            self::fail('يجب أن تمنع قاعدة البيانات تغيير المسار في السجل التاريخي مباشرة.');
        } catch (\Illuminate\Database\QueryException) {
            self::assertSame($scope['route'], (int) DB::table('student_transport_assignments')
                ->where('id', $assignment->id)
                ->value('route_id'));
        }

        $assignment->refresh();
        $assignment->update(['status' => 'inactive', 'end_date' => '2026-10-01']);
        self::assertSame('inactive', $assignment->fresh()->status);
    }

    public function test_active_transport_assignment_history_cannot_be_deleted(): void
    {
        $scope = $this->school();
        $assignment = StudentTransportAssignment::create([
            'enrollment_id' => $scope['enrollment'],
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'route_id' => $scope['route'],
            'vehicle_id' => $scope['vehicle'],
            'start_date' => '2026-09-01',
            'status' => 'active',
        ]);

        try {
            $assignment->delete();
            self::fail('يجب منع حذف سجل تكليف النقل.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('student_transport_assignments', ['id' => $assignment->id]);
        }

        try {
            DB::table('student_transport_assignments')->where('id', $assignment->id)->delete();
            self::fail('يجب أن تمنع قاعدة البيانات حذف سجل تكليف النقل مباشرة.');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertDatabaseHas('student_transport_assignments', ['id' => $assignment->id]);
        }
    }

    public function test_book_copy_cannot_be_reassigned_after_loan_history_exists(): void
    {
        $scope = $this->school();
        $copy = LibraryBookCopy::create([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'book_id' => $scope['book'],
            'barcode' => 'COPY-HISTORY-'.uniqid(),
            'status' => 'available',
        ]);
        LibraryLoan::create([
            'enrollment_id' => $scope['enrollment'],
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'copy_id' => $copy->id,
            'loan_date' => '2026-10-01',
            'due_date' => '2026-10-15',
            'status' => 'borrowed',
        ]);
        $otherBook = DB::table('library_books')->insertGetId([
            'institution_id' => $scope['institution'],
            'title' => 'Another Book',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $copy->update(['book_id' => $otherBook]);
            self::fail('يجب منع تغيير الكتاب المرتبط بنسخة لها سجل إعارات.');
        } catch (ValidationException) {
            self::assertSame($scope['book'], (int) $copy->fresh()->book_id);
        }

        try {
            DB::table('library_book_copies')
                ->where('id', $copy->id)
                ->update(['book_id' => $otherBook]);
            self::fail('يجب أن تمنع قاعدة البيانات إعادة ربط النسخة بكتاب آخر مباشرة.');
        } catch (\Illuminate\Database\QueryException) {
            self::assertSame($scope['book'], (int) DB::table('library_book_copies')
                ->where('id', $copy->id)
                ->value('book_id'));
        }
    }

    public function test_library_loan_identity_cannot_be_reassigned_after_creation(): void
    {
        $scope = $this->school();
        $copy = LibraryBookCopy::create([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'book_id' => $scope['book'],
            'barcode' => 'IDENTITY-'.uniqid(),
            'status' => 'available',
        ]);
        $loan = LibraryLoan::create([
            'enrollment_id' => $scope['enrollment'],
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'copy_id' => $copy->id,
            'loan_date' => '2026-10-01',
            'due_date' => '2026-10-15',
            'status' => 'borrowed',
        ]);
        $secondEnrollment = $this->enrollment($scope);

        try {
            $loan->enrollment_id = $secondEnrollment;
            $loan->save();
            self::fail('يجب منع نقل سجل الإعارة إلى تسجيل طالب آخر.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('library_loans', [
                'id' => $loan->id,
                'enrollment_id' => $scope['enrollment'],
            ]);
        }

        $loan->refresh();
        try {
            $loan->loan_date = '2026-10-02';
            $loan->save();
            self::fail('يجب منع تغيير تاريخ الإعارة بعد تسجيلها.');
        } catch (ValidationException) {
            self::assertTrue(DB::table('library_loans')
                ->where('id', $loan->id)
                ->whereDate('loan_date', '2026-10-01')
                ->exists());
        }

        try {
            DB::table('library_loans')
                ->where('id', $loan->id)
                ->update(['enrollment_id' => $secondEnrollment]);
            self::fail('يجب أن تمنع قاعدة البيانات تغيير المستعير مباشرة.');
        } catch (\Illuminate\Database\QueryException) {
            self::assertSame($scope['enrollment'], (int) DB::table('library_loans')
                ->where('id', $loan->id)
                ->value('enrollment_id'));
        }

        $loan->refresh();
        $loan->update(['due_date' => '2026-10-20']);
        self::assertTrue(DB::table('library_loans')
            ->where('id', $loan->id)
            ->whereDate('due_date', '2026-10-20')
            ->exists());
    }

    public function test_library_loan_history_cannot_be_deleted(): void
    {
        $scope = $this->school();
        $copy = LibraryBookCopy::create([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'book_id' => $scope['book'],
            'barcode' => 'KEEP-'.uniqid(),
            'status' => 'available',
        ]);
        $loan = LibraryLoan::create([
            'enrollment_id' => $scope['enrollment'],
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'copy_id' => $copy->id,
            'loan_date' => '2026-10-01',
            'due_date' => '2026-10-15',
            'status' => 'borrowed',
        ]);

        try {
            $loan->delete();
            self::fail('يجب منع حذف سجل الإعارة للحفاظ على حالة النسخة وسجلها التاريخي.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('library_loans', ['id' => $loan->id]);
            self::assertSame('loaned', $copy->fresh()->status);
        }

        try {
            DB::table('library_loans')->where('id', $loan->id)->delete();
            self::fail('يجب أن تمنع قاعدة البيانات حذف سجل الإعارة مباشرة.');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertDatabaseHas('library_loans', ['id' => $loan->id]);
            self::assertSame('loaned', $copy->fresh()->status);
        }
    }

    public function test_new_borrowed_library_loan_requires_an_active_enrollment(): void
    {
        $scope = $this->school();
        DB::table('enrollments')
            ->where('id', $scope['enrollment'])
            ->update(['status' => 'completed']);
        $copy = LibraryBookCopy::create([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'book_id' => $scope['book'],
            'barcode' => 'INACTIVE-ENROLLMENT-'.uniqid(),
            'status' => 'available',
        ]);

        $this->expectException(ValidationException::class);

        LibraryLoan::create([
            'enrollment_id' => $scope['enrollment'],
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'copy_id' => $copy->id,
            'loan_date' => '2026-10-01',
            'due_date' => '2026-10-15',
        ]);
    }

    public function test_existing_borrowed_loan_can_be_returned_after_enrollment_is_completed(): void
    {
        $scope = $this->school();
        $copy = LibraryBookCopy::create([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'book_id' => $scope['book'],
            'barcode' => 'RETURN-AFTER-EXIT-'.uniqid(),
            'status' => 'available',
        ]);
        $loan = LibraryLoan::create([
            'enrollment_id' => $scope['enrollment'],
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'copy_id' => $copy->id,
            'loan_date' => '2026-10-01',
            'due_date' => '2026-10-15',
            'status' => 'borrowed',
        ]);

        DB::table('enrollments')
            ->where('id', $scope['enrollment'])
            ->update(['status' => 'completed']);

        $loan->update([
            'status' => 'returned',
            'returned_at' => '2026-10-10',
        ]);

        self::assertSame('available', $copy->fresh()->status);
        self::assertSame('returned', $loan->fresh()->status);
    }

    public function test_library_loan_date_must_fall_within_enrollment_academic_year(): void
    {
        $scope = $this->school();
        $copy = LibraryBookCopy::create([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'book_id' => $scope['book'],
            'barcode' => 'OUT-OF-YEAR-'.uniqid(),
            'status' => 'available',
        ]);

        $this->expectException(ValidationException::class);
        LibraryLoan::create([
            'enrollment_id' => $scope['enrollment'],
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'copy_id' => $copy->id,
            'loan_date' => '2027-07-01',
            'due_date' => '2027-07-15',
            'status' => 'borrowed',
        ]);
    }

    public function test_library_loan_updates_copy_status_on_borrow_and_return(): void
    {
        $scope = $this->school();
        $copy = LibraryBookCopy::create([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'book_id' => $scope['book'],
            'barcode' => 'COPY-'.uniqid(),
            'status' => 'available',
        ]);

        $loan = LibraryLoan::create([
            'enrollment_id' => $scope['enrollment'],
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'copy_id' => $copy->id,
            'loan_date' => '2026-10-01',
            'due_date' => '2026-10-15',
            'status' => 'borrowed',
        ]);

        self::assertSame('loaned', $copy->fresh()->status);

        $loan->update([
            'status' => 'returned',
            'returned_at' => '2026-10-10',
        ]);

        self::assertSame('available', $copy->fresh()->status);
    }

    public function test_lost_and_damaged_copies_cannot_be_borrowed_and_lost_loan_marks_copy_lost(): void
    {
        $scope = $this->school();
        $lostCopy = LibraryBookCopy::create([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'book_id' => $scope['book'],
            'barcode' => 'LOST-'.uniqid(),
            'status' => 'lost',
        ]);

        try {
            LibraryLoan::create([
                'enrollment_id' => $scope['enrollment'],
                'branch_id' => $scope['branch'],
                'academic_year_id' => $scope['year'],
                'copy_id' => $lostCopy->id,
                'loan_date' => '2026-10-01',
                'due_date' => '2026-10-15',
                'status' => 'borrowed',
            ]);
            self::fail('يجب منع إعارة نسخة مفقودة.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('library_loans', 0);
        }

        $copy = LibraryBookCopy::create([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'book_id' => $scope['book'],
            'barcode' => 'BORROW-'.uniqid(),
            'status' => 'available',
        ]);
        $loan = LibraryLoan::create([
            'enrollment_id' => $scope['enrollment'],
            'branch_id' => $scope['branch'],
            'academic_year_id' => $scope['year'],
            'copy_id' => $copy->id,
            'loan_date' => '2026-10-01',
            'due_date' => '2026-10-15',
            'status' => 'borrowed',
        ]);
        $loan->update(['status' => 'lost']);

        self::assertSame('lost', $copy->fresh()->status);
    }

    private function school(): array
    {
        $now = now();
        $institution = DB::table('institutions')->insertGetId([
            'name' => 'Transport Library Test School',
            'code' => 'TL-'.uniqid(),
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $branch = DB::table('branches')->insertGetId([
            'institution_id' => $institution,
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $year = DB::table('academic_years')->insertGetId([
            'institution_id' => $institution,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'is_current' => true,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $class = DB::table('classes')->insertGetId([
            'institution_id' => $institution,
            'name' => 'Grade One',
            'code' => 'G1',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $section = DB::table('sections')->insertGetId([
            'institution_id' => $institution,
            'branch_id' => $branch,
            'class_id' => $class,
            'academic_year_id' => $year,
            'name' => 'A',
            'capacity' => 30,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $student = DB::table('students')->insertGetId([
            'institution_id' => $institution,
            'branch_id' => $branch,
            'student_no' => 'TL-ST-'.uniqid(),
            'full_name' => 'Transport Test Student',
            'gender' => 'male',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $enrollment = DB::table('enrollments')->insertGetId([
            'student_id' => $student,
            'branch_id' => $branch,
            'section_id' => $section,
            'academic_year_id' => $year,
            'enrollment_date' => '2026-09-01',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $route = DB::table('transport_routes')->insertGetId([
            'institution_id' => $institution,
            'branch_id' => $branch,
            'name' => 'Main Route',
            'code' => 'R-'.uniqid(),
            'direction' => 'round_trip',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $vehicle = DB::table('transport_vehicles')->insertGetId([
            'institution_id' => $institution,
            'branch_id' => $branch,
            'plate_number' => 'BUS-'.uniqid(),
            'capacity' => 1,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $stop = DB::table('transport_route_stops')->insertGetId([
            'route_id' => $route,
            'branch_id' => $branch,
            'name' => 'Main Stop',
            'sequence' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $book = DB::table('library_books')->insertGetId([
            'institution_id' => $institution,
            'title' => 'Test Book',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return compact('institution', 'branch', 'year', 'section', 'student', 'enrollment', 'route', 'vehicle', 'stop', 'book');
    }

    private function enrollment(array $scope): int
    {
        $now = now();
        $student = DB::table('students')->insertGetId([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'student_no' => 'TL-ST-'.uniqid(),
            'full_name' => 'Second Transport Student',
            'gender' => 'female',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::table('enrollments')->insertGetId([
            'student_id' => $student,
            'branch_id' => $scope['branch'],
            'section_id' => $scope['section'],
            'academic_year_id' => $scope['year'],
            'enrollment_date' => '2026-09-01',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
