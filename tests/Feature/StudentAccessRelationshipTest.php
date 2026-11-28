<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Services\StudentAccessService;
use App\Services\StudentAlertQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentAccessRelationshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_institution_bound_platform_role_cannot_view_global_alerts(): void
    {
        $localScope = $this->schoolScope();
        $otherScope = $this->schoolScope();
        $user = User::factory()->create();

        $roleId = DB::table('roles')->insertGetId([
            'name' => 'Platform Auditor',
            'slug' => 'platform-auditor',
            'scope' => 'platform',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $permissionId = DB::table('permissions')->insertGetId([
            'name' => 'View alerts',
            'slug' => 'alerts.view',
            'module' => 'alerts',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('role_permissions')->insert([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role_id' => $roleId,
            'institution_id' => $localScope['institution'],
            'branch_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $localStudent = $this->student($localScope, 'ST-LOCAL-ALERT');
        $remoteStudent = $this->student($otherScope, 'ST-REMOTE-ALERT');

        foreach ([$localStudent, $remoteStudent] as $studentId) {
            DB::table('student_alerts')->insert([
                'student_id' => $studentId,
                'category' => 'general_risk',
                'severity' => 'warning',
                'title' => 'Scope test alert',
                'message' => 'Alert visibility scope test',
                'status' => 'new',
                'detected_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $visibleStudentIds = app(StudentAlertQueryService::class)
            ->forUser($user)
            ->pluck('student_id')
            ->all();

        self::assertSame([$localStudent], array_map('intval', $visibleStudentIds));
    }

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

    public function test_soft_deleting_primary_guardian_releases_link_for_replacement(): void
    {
        $scope = $this->schoolScope();
        $studentId = $this->student($scope, 'ST-GUARDIAN-REPLACEMENT');
        $student = Student::query()->findOrFail($studentId);

        $guardian = Guardian::create([
            'institution_id' => $scope['institution'],
            'full_name' => 'Original Primary Guardian',
            'phone' => '770000111',
        ]);

        $student->guardians()->attach($guardian->id, [
            'relationship' => 'father',
            'is_primary' => true,
            'can_receive_notifications' => true,
        ]);

        $guardian->delete();

        $this->assertDatabaseHas('guardian_student', [
            'student_id' => $studentId,
            'guardian_id' => $guardian->id,
            'is_primary' => false,
            'can_receive_notifications' => false,
        ]);

        $replacement = Guardian::create([
            'institution_id' => $scope['institution'],
            'full_name' => 'Replacement Primary Guardian',
            'phone' => '770000112',
        ]);

        $student->guardians()->attach($replacement->id, [
            'relationship' => 'mother',
            'is_primary' => true,
            'can_receive_notifications' => true,
        ]);

        self::assertSame(2, DB::table('guardian_student')->where('student_id', $studentId)->count());
        self::assertSame(1, DB::table('guardian_student')
            ->where('student_id', $studentId)
            ->where('is_primary', true)
            ->count());
        self::assertSame(
            [$replacement->id],
            $student->fresh()->guardians()->pluck('guardians.id')->all()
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

    public function test_branch_scoped_parent_sees_alerts_only_for_linked_students_in_that_branch(): void
    {
        $scope = $this->schoolScope();
        $parent = User::factory()->create();
        $this->assignRole($parent, 'parent', $scope);

        $roleId = DB::table('user_roles')->where('user_id', $parent->id)->value('role_id');
        $permissionId = DB::table('permissions')->insertGetId([
            'name' => 'View alerts',
            'slug' => 'alerts.view',
            'module' => 'alerts',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('role_permissions')->insert([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherBranch = DB::table('branches')->insertGetId([
            'institution_id' => $scope['institution'],
            'name' => 'Other Branch',
            'code' => 'OTHER',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $localStudent = $this->student($scope, 'ST-PARENT-LOCAL');
        $remoteStudent = DB::table('students')->insertGetId([
            'institution_id' => $scope['institution'],
            'branch_id' => $otherBranch,
            'student_no' => 'ST-PARENT-REMOTE',
            'full_name' => 'Student In Other Branch',
            'gender' => 'male',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $guardianId = DB::table('guardians')->insertGetId([
            'institution_id' => $scope['institution'],
            'user_id' => $parent->id,
            'full_name' => 'Branch Scoped Parent',
            'phone' => '770000097',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([$localStudent, $remoteStudent] as $studentId) {
            DB::table('guardian_student')->insert([
                'institution_id' => $scope['institution'],
                'student_id' => $studentId,
                'guardian_id' => $guardianId,
                'relationship' => 'father',
                'is_primary' => true,
                'can_receive_notifications' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('student_alerts')->insert([
                'student_id' => $studentId,
                'category' => 'general_risk',
                'severity' => 'warning',
                'title' => 'Test alert',
                'message' => 'Test alert message',
                'status' => 'new',
                'detected_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $visibleStudentIds = app(StudentAlertQueryService::class)
            ->forUser($parent)
            ->pluck('student_id')
            ->all();

        self::assertSame([$localStudent], array_map('intval', $visibleStudentIds));
    }

    public function test_teacher_cannot_access_students_through_an_assignment_from_a_past_year(): void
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

        $currentSection = $this->section($scope, 'CURRENT');
        $student = $this->student($scope, 'ST-CURRENT');
        $this->enroll($student, $currentSection, $scope);

        $pastYear = DB::table('academic_years')->insertGetId([
            'institution_id' => $scope['institution'],
            'name' => '2025-2026',
            'start_date' => '2025-09-01',
            'end_date' => '2026-06-30',
            'is_current' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $pastSection = DB::table('sections')->insertGetId([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'class_id' => $scope['class'],
            'academic_year_id' => $pastYear,
            'name' => 'PAST',
            'capacity' => 30,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('teaching_assignments')->insert([
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'teacher_id' => $staffId,
            'subject_id' => $scope['subject'],
            'section_id' => $pastSection,
            'academic_year_id' => $pastYear,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        self::assertFalse(
            app(StudentAccessService::class)->canAccess(
                $teacher,
                Student::findOrFail($student),
                'students.view'
            )
        );
    }

    public function test_parent_guardian_account_from_another_institution_cannot_access_student(): void
    {
        $studentScope = $this->schoolScope();
        $otherScope = $this->schoolScope();
        $parent = User::factory()->create();
        $this->assignRole($parent, 'parent', $studentScope);

        DB::table('guardians')->insert([
            'institution_id' => $otherScope['institution'],
            'user_id' => $parent->id,
            'full_name' => 'Guardian In Another Institution',
            'phone' => '770000099',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $student = $this->student($studentScope, 'ST-OTHER-INSTITUTION');

        self::assertFalse(
            app(StudentAccessService::class)->canAccess(
                $parent,
                Student::findOrFail($student),
                'students.view'
            )
        );
    }

    public function test_parent_link_does_not_bypass_students_view_permission(): void
    {
        $scope = $this->schoolScope();
        $parent = User::factory()->create();
        $this->assignRoleWithoutStudentPermission($parent, 'parent', $scope);
        $student = $this->student($scope, 'ST-NO-PERMISSION');

        $guardianId = DB::table('guardians')->insertGetId([
            'institution_id' => $scope['institution'],
            'user_id' => $parent->id,
            'full_name' => 'Linked Guardian',
            'phone' => '770000098',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('guardian_student')->insert([
            'institution_id' => $scope['institution'],
            'student_id' => $student,
            'guardian_id' => $guardianId,
            'relationship' => 'father',
            'is_primary' => true,
            'can_receive_notifications' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        self::assertFalse(
            app(StudentAccessService::class)->canAccess(
                $parent,
                Student::findOrFail($student),
                'students.view'
            )
        );
    }

    private function assignRoleWithoutStudentPermission(User $user, string $slug, array $scope): void
    {
        $now = now();
        $roleId = DB::table('roles')->insertGetId([
            'name' => ucfirst($slug),
            'slug' => $slug.'-no-student-permission',
            'scope' => 'branch',
            'is_active' => true,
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
