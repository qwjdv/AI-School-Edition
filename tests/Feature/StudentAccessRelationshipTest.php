<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use App\Services\StudentAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentAccessRelationshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_can_access_only_students_in_assigned_sections(): void
    {
        $scope = $this->schoolScope();
        $teacher = User::factory()->create();
        $this->assignRole($teacher, 'teacher', $scope);
        $staffId = DB::table('staff')->insertGetId([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'user_id' => $teacher->id,
            'job_title' => 'Teacher',
            'employment_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $assignedSection = $this->section($scope, 'A');
        $otherSection = $this->section($scope, 'B');
        $assignedStudent = $this->student($scope, 'ST-A');
        $otherStudent = $this->student($scope, 'ST-B');

        $this->enroll($assignedStudent, $assignedSection, $scope);
        $this->enroll($otherStudent, $otherSection, $scope);

        DB::table('teaching_assignments')->insert([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'teacher_id' => $staffId,
            'subject_id' => $scope['subject'],
            'section_id' => $assignedSection,
            'academic_year_id' => $scope['year'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $access = app(StudentAccessService::class);

        self::assertTrue($access->canAccess($teacher, Student::findOrFail($assignedStudent), 'students.view'));
        self::assertFalse($access->canAccess($teacher, Student::findOrFail($otherStudent), 'students.view'));
    }

    public function test_teacher_without_active_staff_record_cannot_access_students(): void
    {
        $scope = $this->schoolScope();
        $teacher = User::factory()->create();
        $this->assignRole($teacher, 'teacher', $scope);
        $section = $this->section($scope, 'A');
        $student = $this->student($scope, 'ST-INACTIVE');
        $this->enroll($student, $section, $scope);

        DB::table('staff')->insert([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'user_id' => $teacher->id,
            'job_title' => 'Teacher',
            'employment_status' => 'inactive',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        self::assertFalse(
            app(StudentAccessService::class)->canAccess($teacher, Student::findOrFail($student), 'students.view')
        );
    }

    public function test_parent_can_access_linked_student_but_not_unlinked_students(): void
    {
        $scope = $this->schoolScope();
        $parent = User::factory()->create();
        $this->assignRole($parent, 'parent', $scope);

        $linkedStudent = $this->student($scope, 'ST-CHILD');
        $otherStudent = $this->student($scope, 'ST-OTHER');
        $guardianId = DB::table('guardians')->insertGetId([
            'institution_id' => $scope['institution'],
            'user_id' => $parent->id,
            'full_name' => 'Parent Test',
            'phone' => '770000001',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('guardian_student')->insert([
            'institution_id' => $scope['institution'],
            'student_id' => $linkedStudent,
            'guardian_id' => $guardianId,
            'relationship' => 'father',
            'is_primary' => true,
            'can_receive_notifications' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $access = app(StudentAccessService::class);
        self::assertTrue($access->canAccess($parent, Student::findOrFail($linkedStudent), 'students.view'));
        self::assertFalse($access->canAccess($parent, Student::findOrFail($otherStudent), 'students.view'));
    }

    public function test_parent_role_without_guardian_link_cannot_access_students(): void
    {
        $scope = $this->schoolScope();
        $parent = User::factory()->create();
        $this->assignRole($parent, 'parent', $scope);
        $student = $this->student($scope, 'ST-NO-GUARDIAN');

        self::assertFalse(
            app(StudentAccessService::class)->canAccess($parent, Student::findOrFail($student), 'students.view')
        );
    }

    private function schoolScope(): array
    {
        $now = now();
        $institution = DB::table('institutions')->insertGetId([
            'name' => 'Relationship Test School',
            'code' => 'REL-'.uniqid(),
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
            'name' => 'Grade 1',
            'code' => 'G1',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $subject = DB::table('subjects')->insertGetId([
            'institution_id' => $institution,
            'name' => 'Mathematics',
            'code' => 'MATH',
            'type' => 'compulsory',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return compact('institution', 'branch', 'year', 'class', 'subject');
    }

    private function section(array $scope, string $name): int
    {
        return DB::table('sections')->insertGetId([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'class_id' => $scope['class'],
            'academic_year_id' => $scope['year'],
            'name' => $name,
            'capacity' => 30,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function student(array $scope, string $number): int
    {
        return DB::table('students')->insertGetId([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'student_no' => $number,
            'full_name' => $number,
            'gender' => 'male',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function enroll(int $student, int $section, array $scope): void
    {
        DB::table('enrollments')->insert([
            'student_id' => $student,
            'branch_id' => $scope['branch'],
            'section_id' => $section,
            'academic_year_id' => $scope['year'],
            'enrollment_date' => '2026-09-01',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assignRole(User $user, string $slug, array $scope): void
    {
        $now = now();
        $roleId = DB::table('roles')->insertGetId([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'scope' => 'branch',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $permissionId = DB::table('permissions')->insertGetId([
            'name' => 'View students',
            'slug' => 'students.view',
            'module' => 'students',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('role_permissions')->insert([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role_id' => $roleId,
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
