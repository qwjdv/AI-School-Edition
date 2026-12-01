<?php

namespace Tests\Feature;

use App\Models\Staff;
use App\Models\TeachingAssignment;
use App\Models\TimetableEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TimetableOverlapIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_overlapping_entries_for_the_same_section_are_rejected(): void
    {
        $scope = $this->schoolScope();
        $assignment = $this->assignment($scope['teacher_one'], $scope['section_one'], $scope);

        $this->entry($assignment, $scope['section_one'], '08:00', '09:00');

        $this->expectException(ValidationException::class);

        $this->entry($assignment, $scope['section_one'], '08:30', '09:30');
    }

    public function test_database_default_active_timetable_entries_still_enforce_overlap_rules(): void
    {
        $scope = $this->schoolScope();
        $assignment = $this->assignment($scope['teacher_one'], $scope['section_one'], $scope);

        $attributes = [
            'teaching_assignment_id' => $assignment->id,
            'section_id' => $scope['section_one'],
            'day_of_week' => 1,
            'starts_at' => '08:00',
            'ends_at' => '09:00',
            'effective_from' => '2026-09-01',
        ];

        $first = TimetableEntry::create($attributes);

        $this->assertTrue((bool) $first->fresh()->is_active);

        $this->expectException(ValidationException::class);

        TimetableEntry::create(array_merge($attributes, [
            'starts_at' => '08:30',
            'ends_at' => '09:30',
        ]));
    }

    public function test_overlapping_entries_for_the_same_teacher_are_rejected_across_sections(): void
    {
        $scope = $this->schoolScope();
        $firstAssignment = $this->assignment($scope['teacher_one'], $scope['section_one'], $scope);
        $secondAssignment = $this->assignment($scope['teacher_one'], $scope['section_two'], $scope);

        $this->entry($firstAssignment, $scope['section_one'], '08:00', '09:00');

        $this->expectException(ValidationException::class);

        $this->entry($secondAssignment, $scope['section_two'], '08:30', '09:30');
    }

    public function test_overlapping_room_bookings_are_rejected_within_a_branch(): void
    {
        $scope = $this->schoolScope();
        $firstAssignment = $this->assignment($scope['teacher_one'], $scope['section_one'], $scope);
        $secondAssignment = $this->assignment($scope['teacher_two'], $scope['section_two'], $scope);

        $this->entry($firstAssignment, $scope['section_one'], '08:00', '09:00', 'Room 1');

        $this->expectException(ValidationException::class);

        $this->entry($secondAssignment, $scope['section_two'], '08:30', '09:30', 'Room 1');
    }

    public function test_teacher_cannot_be_deactivated_while_active_timetable_entries_exist(): void
    {
        $scope = $this->schoolScope();
        $assignment = $this->assignment($scope['teacher_one'], $scope['section_one'], $scope);
        $this->entry($assignment, $scope['section_one'], '08:00', '09:00');

        $teacher = Staff::query()->findOrFail($scope['teacher_one']);

        $this->expectException(ValidationException::class);

        $teacher->update(['employment_status' => 'inactive']);
    }

    public function test_adjacent_entries_and_non_overlapping_effective_periods_are_allowed(): void
    {
        $scope = $this->schoolScope();
        $assignment = $this->assignment($scope['teacher_one'], $scope['section_one'], $scope);

        $this->entry($assignment, $scope['section_one'], '08:00', '09:00', 'Room 1', '2026-09-01', '2026-10-31');

        $adjacent = $this->entry($assignment, $scope['section_one'], '09:00', '10:00', 'Room 1');

        $historical = $this->entry(
            $assignment,
            $scope['section_one'],
            '08:00',
            '09:00',
            'Room 1',
            '2026-11-01',
            '2027-06-30'
        );

        $this->assertDatabaseHas('timetable_entries', ['id' => $adjacent->id]);
        $this->assertDatabaseHas('timetable_entries', ['id' => $historical->id]);
    }

    private function schoolScope(): array
    {
        $timestamp = now()->toDateTimeString();

        $institutionId = DB::table('institutions')->insertGetId([
            'name' => 'Timetable Integrity School',
            'code' => 'TT-'.uniqid(),
            'status' => 'active',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $branchId = DB::table('branches')->insertGetId([
            'institution_id' => $institutionId,
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'status' => 'active',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $yearId = DB::table('academic_years')->insertGetId([
            'institution_id' => $institutionId,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'is_current' => true,
            'status' => 'active',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $classId = DB::table('classes')->insertGetId([
            'institution_id' => $institutionId,
            'name' => 'First Grade',
            'code' => 'G1',
            'is_active' => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $sectionOne = $this->section($institutionId, $branchId, $classId, $yearId, 'A', $timestamp);
        $sectionTwo = $this->section($institutionId, $branchId, $classId, $yearId, 'B', $timestamp);

        $subjectId = DB::table('subjects')->insertGetId([
            'institution_id' => $institutionId,
            'name' => 'Mathematics',
            'code' => 'MATH',
            'type' => 'compulsory',
            'is_active' => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $teacherOne = $this->teacher($institutionId, $branchId, $timestamp);
        $teacherTwo = $this->teacher($institutionId, $branchId, $timestamp);

        return [
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'academic_year_id' => $yearId,
            'subject_id' => $subjectId,
            'section_one' => $sectionOne,
            'section_two' => $sectionTwo,
            'teacher_one' => $teacherOne,
            'teacher_two' => $teacherTwo,
        ];
    }

    private function section(
        int $institutionId,
        int $branchId,
        int $classId,
        int $yearId,
        string $name,
        string $timestamp
    ): int {
        return DB::table('sections')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'class_id' => $classId,
            'academic_year_id' => $yearId,
            'name' => $name,
            'capacity' => 30,
            'is_active' => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    private function teacher(int $institutionId, int $branchId, string $timestamp): int
    {
        return DB::table('staff')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'job_title' => 'Teacher',
            'employment_status' => 'active',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    private function assignment(int $teacherId, int $sectionId, array $scope): TeachingAssignment
    {
        return TeachingAssignment::create([
            'teacher_id' => $teacherId,
            'subject_id' => $scope['subject_id'],
            'section_id' => $sectionId,
            'academic_year_id' => $scope['academic_year_id'],
        ]);
    }

    private function entry(
        TeachingAssignment $assignment,
        int $sectionId,
        string $start,
        string $end,
        ?string $room = null,
        ?string $effectiveFrom = '2026-09-01',
        ?string $effectiveUntil = null
    ): TimetableEntry {
        return TimetableEntry::create([
            'teaching_assignment_id' => $assignment->id,
            'section_id' => $sectionId,
            'day_of_week' => 1,
            'starts_at' => $start,
            'ends_at' => $end,
            'room' => $room,
            'effective_from' => $effectiveFrom,
            'effective_until' => $effectiveUntil,
            'is_active' => true,
        ]);
    }
}
