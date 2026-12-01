<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\Section;
use App\Models\User;
use App\Services\EnrollmentTransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EnrollmentTransferServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_transfer_updates_enrollment_and_records_history_and_audit(): void
    {
        $scope = $this->school();
        $actor = User::factory()->create();

        $transfer = app(EnrollmentTransferService::class)->transfer(
            Enrollment::query()->findOrFail($scope['enrollment']),
            $scope['target_section'],
            '2026-10-01',
            $actor->id,
            'Classroom adjustment'
        );

        self::assertSame($scope['target_section'], (int) $transfer->to_section_id);
        self::assertSame($scope['current_section'], (int) $transfer->from_section_id);
        self::assertSame($scope['target_section'], (int) Enrollment::query()
            ->findOrFail($scope['enrollment'])->section_id);

        $this->assertDatabaseHas('enrollment_transfers', [
            'id' => $transfer->id,
            'enrollment_id' => $scope['enrollment'],
            'from_section_id' => $scope['current_section'],
            'to_section_id' => $scope['target_section'],
            'transferred_by' => $actor->id,
            'reason' => 'Classroom adjustment',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $actor->id,
            'event' => 'enrollment.transferred',
            'auditable_id' => $transfer->id,
        ]);
    }

    public function test_direct_model_transfer_creation_updates_enrollment_atomically(): void
    {
        $scope = $this->school();

        $transfer = \App\Models\EnrollmentTransfer::create([
            'enrollment_id' => $scope['enrollment'],
            'from_section_id' => $scope['current_section'],
            'to_section_id' => $scope['target_section'],
            'transfer_date' => '2026-10-01',
            'reason' => 'Direct model transfer',
        ]);

        self::assertSame($scope['target_section'], (int) Enrollment::query()
            ->findOrFail($scope['enrollment'])->section_id);
        $this->assertDatabaseHas('enrollment_transfers', [
            'id' => $transfer->id,
            'enrollment_id' => $scope['enrollment'],
            'from_section_id' => $scope['current_section'],
            'to_section_id' => $scope['target_section'],
        ]);
    }

    public function test_direct_model_transfer_rejects_a_full_target_section(): void
    {
        $scope = $this->school();
        $now = now();
        DB::table('sections')->where('id', $scope['target_section'])->update(['capacity' => 1]);

        $otherStudent = DB::table('students')->insertGetId([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'student_no' => 'ST-FULL-'.uniqid(),
            'full_name' => 'Existing Target Student',
            'gender' => 'male',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('enrollments')->insert([
            'student_id' => $otherStudent,
            'branch_id' => $scope['branch'],
            'section_id' => $scope['target_section'],
            'academic_year_id' => $scope['academic_year'],
            'enrollment_date' => '2026-09-01',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        try {
            \\App\\Models\\EnrollmentTransfer::create([
                'enrollment_id' => $scope['enrollment'],
                'from_section_id' => $scope['current_section'],
                'to_section_id' => $scope['target_section'],
                'transfer_date' => '2026-10-01',
                'reason' => 'Should be rejected',
            ]);
            self::fail('يجب منع النقل المباشر إلى شعبة ممتلئة.');
        } catch (ValidationException) {
            self::assertSame($scope['current_section'], (int) Enrollment::query()
                ->findOrFail($scope['enrollment'])->section_id);
            $this->assertDatabaseCount('enrollment_transfers', 0);
        }
    }

    public function test_enrollment_transfer_history_cannot_be_deleted(): void
    {
        $scope = $this->school();
        $actor = User::factory()->create();
        $transfer = app(EnrollmentTransferService::class)->transfer(
            Enrollment::query()->findOrFail($scope['enrollment']),
            $scope['target_section'],
            '2026-10-01',
            $actor->id
        );

        $this->expectException(ValidationException::class);
        $transfer->delete();
    }

    public function test_enrollment_transfer_history_cannot_be_updated_or_deleted_directly(): void
    {
        $scope = $this->school();
        $actor = User::factory()->create();
        $transfer = app(EnrollmentTransferService::class)->transfer(
            Enrollment::query()->findOrFail($scope['enrollment']),
            $scope['target_section'],
            '2026-10-01',
            $actor->id,
            'Classroom adjustment'
        );

        $transfer->reason = 'Changed history';
        try {
            $transfer->save();
            self::fail('يجب منع تعديل سجل انتقال محفوظ.');
        } catch (ValidationException) {
            self::assertSame('Classroom adjustment', $transfer->fresh()->reason);
        }

        try {
            DB::table('enrollment_transfers')->where('id', $transfer->id)->update(['reason' => 'Direct SQL update']);
            self::fail('يجب منع تعديل سجل الانتقال مباشرة من قاعدة البيانات.');
        } catch (\Illuminate\Database\QueryException) {
            self::assertSame('Classroom adjustment', DB::table('enrollment_transfers')->where('id', $transfer->id)->value('reason'));
        }

        try {
            DB::table('enrollment_transfers')->where('id', $transfer->id)->delete();
            self::fail('يجب منع حذف سجل الانتقال مباشرة من قاعدة البيانات.');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertDatabaseHas('enrollment_transfers', ['id' => $transfer->id]);
        }
    }

    public function test_transfer_rejects_a_different_class_without_partial_changes(): void
    {
        $scope = $this->school();
        $otherClass = DB::table('classes')->insertGetId([
            'institution_id' => $scope['institution'],
            'name' => 'Grade Two',
            'code' => 'G2',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $invalidSection = DB::table('sections')->insertGetId([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'class_id' => $otherClass,
            'academic_year_id' => $scope['academic_year'],
            'name' => 'A',
            'capacity' => 30,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            app(EnrollmentTransferService::class)->transfer(
                Enrollment::query()->findOrFail($scope['enrollment']),
                $invalidSection,
                '2026-10-01',
                User::factory()->create()->id
            );
            self::fail('يجب رفض النقل إلى صف مختلف.');
        } catch (ValidationException) {
            self::assertSame($scope['current_section'], (int) Enrollment::query()
                ->findOrFail($scope['enrollment'])->section_id);
            $this->assertDatabaseCount('enrollment_transfers', 0);
            $this->assertDatabaseCount('audit_logs', 0);
        }
    }

    public function test_transfer_date_must_fall_within_the_enrollment_academic_year(): void
    {
        $scope = $this->school();
        DB::table('academic_years')->where('id', $scope['academic_year'])
            ->update(['end_date' => '2026-09-30']);
        $actor = User::factory()->create();

        try {
            app(EnrollmentTransferService::class)->transfer(
                Enrollment::query()->findOrFail($scope['enrollment']),
                $scope['target_section'],
                '2026-10-01',
                $actor->id
            );
            self::fail('يجب رفض النقل بتاريخ خارج السنة الدراسية للتسجيل.');
        } catch (ValidationException) {
            self::assertSame($scope['current_section'], (int) Enrollment::query()
                ->findOrFail($scope['enrollment'])->section_id);
            $this->assertDatabaseCount('enrollment_transfers', 0);
        }
    }

    public function test_future_transfer_date_is_rejected_without_partial_changes(): void
    {
        $scope = $this->school();
        $actor = User::factory()->create();

        try {
            app(EnrollmentTransferService::class)->transfer(
                Enrollment::query()->findOrFail($scope['enrollment']),
                $scope['target_section'],
                now()->addDay()->toDateString(),
                $actor->id
            );
            self::fail('يجب رفض تاريخ نقل مستقبلي لأن النقل يطبق فوراً.');
        } catch (ValidationException) {
            self::assertSame($scope['current_section'], (int) Enrollment::query()
                ->findOrFail($scope['enrollment'])->section_id);
            $this->assertDatabaseCount('enrollment_transfers', 0);
        }
    }

    public function test_transfer_date_cannot_go_back_before_a_previous_transfer(): void
    {
        $scope = $this->school();
        $actor = User::factory()->create();
        $service = app(EnrollmentTransferService::class);

        $service->transfer(
            Enrollment::query()->findOrFail($scope['enrollment']),
            $scope['target_section'],
            '2026-10-01',
            $actor->id
        );

        try {
            $service->transfer(
                Enrollment::query()->findOrFail($scope['enrollment']),
                $scope['current_section'],
                '2026-09-30',
                $actor->id
            );
            self::fail('يجب منع تاريخ انتقال يسبق الانتقال السابق.');
        } catch (ValidationException) {
            self::assertSame($scope['target_section'], (int) Enrollment::query()
                ->findOrFail($scope['enrollment'])->section_id);
            $this->assertDatabaseCount('enrollment_transfers', 1);
        }
    }

    public function test_transfer_rejects_a_second_transfer_on_the_same_date(): void
    {
        $scope = $this->school();
        $actor = User::factory()->create();
        $service = app(EnrollmentTransferService::class);

        $service->transfer(
            Enrollment::query()->findOrFail($scope['enrollment']),
            $scope['target_section'],
            '2026-10-01',
            $actor->id
        );

        try {
            $service->transfer(
                Enrollment::query()->findOrFail($scope['enrollment']),
                $scope['current_section'],
                '2026-10-01',
                $actor->id
            );
            self::fail('يجب منع تنفيذ انتقالين للتسجيل نفسه في اليوم ذاته.');
        } catch (ValidationException) {
            self::assertSame($scope['target_section'], (int) Enrollment::query()
                ->findOrFail($scope['enrollment'])->section_id);
            $this->assertDatabaseCount('enrollment_transfers', 1);
        }
    }

    public function test_direct_section_change_is_rejected_without_transfer_history(): void
    {
        $scope = $this->school();
        $enrollment = Enrollment::query()->findOrFail($scope['enrollment']);

        try {
            $enrollment->update(['section_id' => $scope['target_section']]);
            self::fail('يجب منع تغيير الشعبة دون سجل انتقال.');
        } catch (ValidationException) {
            self::assertSame($scope['current_section'], (int) $enrollment->fresh()->section_id);
            $this->assertDatabaseCount('enrollment_transfers', 0);
        }
    }

    public function test_section_capacity_cannot_be_reduced_below_active_enrollments(): void
    {
        $scope = $this->school();
        $now = now();
        $student = DB::table('students')->insertGetId([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'student_no' => 'ST-'.uniqid(),
            'full_name' => 'Second Capacity Student',
            'gender' => 'male',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('enrollments')->insert([
            'student_id' => $student,
            'branch_id' => $scope['branch'],
            'section_id' => $scope['current_section'],
            'academic_year_id' => $scope['academic_year'],
            'enrollment_date' => '2026-09-01',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        try {
            Section::query()->findOrFail($scope['current_section'])->update(['capacity' => 1]);
            self::fail('يجب منع خفض السعة دون عدد التسجيلات النشطة.');
        } catch (ValidationException) {
            self::assertSame(30, (int) Section::query()->findOrFail($scope['current_section'])->capacity);
        }
    }

    private function school(): array
    {
        $now = now();
        $institution = DB::table('institutions')->insertGetId([
            'name' => 'Transfer Service School',
            'code' => 'TR-'.uniqid(),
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
        $academicYear = DB::table('academic_years')->insertGetId([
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
        $currentSection = $this->section($institution, $branch, $class, $academicYear, 'A');
        $targetSection = $this->section($institution, $branch, $class, $academicYear, 'B');
        $student = DB::table('students')->insertGetId([
            'institution_id' => $institution,
            'branch_id' => $branch,
            'student_no' => 'ST-'.uniqid(),
            'full_name' => 'Transfer Test Student',
            'gender' => 'male',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $enrollment = DB::table('enrollments')->insertGetId([
            'student_id' => $student,
            'branch_id' => $branch,
            'section_id' => $currentSection,
            'academic_year_id' => $academicYear,
            'enrollment_date' => '2026-09-01',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return compact('institution', 'branch', 'academicYear', 'currentSection', 'targetSection', 'enrollment')
            + ['academic_year' => $academicYear, 'current_section' => $currentSection, 'target_section' => $targetSection];
    }

    private function section(int $institution, int $branch, int $class, int $academicYear, string $name): int
    {
        return DB::table('sections')->insertGetId([
            'institution_id' => $institution,
            'branch_id' => $branch,
            'class_id' => $class,
            'academic_year_id' => $academicYear,
            'name' => $name,
            'capacity' => 30,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
