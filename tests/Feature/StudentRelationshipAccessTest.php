<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use App\Services\StudentAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentRelationshipAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_can_access_only_students_in_assigned_current_section(): void
    {
        $school = $this->schoolWithTwoSections();
        $teacher = User::factory()->create();
        $this->grantScopedPermission($teacher, $school['institution'], $school['branch'], 'teacher');

        $staffId = DB::table('staff')->insertGetId([
            'institution_id' => $school['institution'],
            'branch_id' => $school['branch'],
            'user_id' => $teacher->id,
            'job_title' => 'Teacher',
            'employment_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('teaching_assignments')->insert([
            'teacher_id' => $staffId,
            'subject_id' => $school['subject'],
            'section_id' => $school['section_a'],
            'academic_year_id' => $school['year'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $access = app(StudentAccessService::class);

        self::assertTrue($access->canAccess(
            $teacher,
            Student::findOrFail($school['student_a']),
            'students.view'
        ));

        self::assertFalse($access->canAccess(
            $teacher,
            Student::findOrFail($school['student_b']),
            'students.view'
        ));
    }

    public function test_parent_can_access_only_linked_students_and_requires_guardian_link(): void
    {
        $school = $this->schoolWithTwoSections();
        $parent = User::factory()->create();
        $this->grantScopedPermission($parent, $school['institution'], $school['branch'], 'parent');

        $guardianId = DB::table('guardians')->insertGetId([
            'institution_id' => $school['institution'],
            'user_id' => $parent->id,
            'full_name' => 'Test Guardian',
            'phone' => '700000001',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('guardian_student')->insert([
            'student_id' => $school['student_a'],
            'guardian_id' => $guardianId,
            'institution_id' => $school['institution'],
            'relationship' => 'father',
            'is_primary' => true,
            'can_receive_notifications' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $access = app(StudentAccessService::class);

        self::assertTrue($access->canAccess(
            $parent,
            Student::findOrFail($school['student_a']),
            'students.view'
        ));

        self::assertFalse($access->canAccess(
            $parent,
            Student::findOrFail($school['student_b']),
            'students.view'
        ));

        $unlinkedParent = User::factory()->create();
        $this->grantScopedPermission($unlinkedParent, $school['institution'], $school['branch'], 'parent');

        self::assertFalse($access->canAccess(
            $unlinkedParent,
            Student::findOrFail($school['student_a']),
            'students.view'
        ));
    }

    private function schoolWithTwoSections(): array
    {
        $now = now();

        $institution = DB::table('institutions')->insertGetId([
            'name' => 'Relationship Access School',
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
            'name' => 'Current Year',
            'start_date' => now()->subMonths(2)->toDateString(),
            'end_date' => now()->addMonths(8)->toDateString(),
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

        $subject = DB::table('subjects')->insertGetId([
            'institution_id' => $institution,
            'name' => 'Mathematics',
            'code' => 'MATH',
            'type' => 'compulsory',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $sections = [];
        foreach (['A', 'B'] as $name) {
            $sections[] = DB::table('sections')->insertGetId([
                'institution_id' => $institution,
                'branch_id' => $branch,
                'class_id' => $class,
                'academic_year_id' => $year,
                'name' => $name,
                'capacity' => 30,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $students = [];
        foreach (['A', 'B'] as $index => $name) {
            $student = DB::table('students')->insertGetId([
                'institution_id' => $institution,
                'branch_id' => $branch,
                'student_no' => 'REL-'.$name,
                'full_name' => 'Student '.$name,
                'gender' => 'male',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('enrollments')->insert([
                'student_id' => $student,
                'section_id' => $sections[$index],
                'academic_year_id' => $year,
                'enrollment_date' => now()->toDateString(),
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $students[] = $student;
        }

        return [
            'institution' => $institution,
            'branch' => $branch,
            'year' => $year,
            'subject' => $subject,
            'section_a' => $sections[0],
            'student_a' => $students[0],
            'student_b' => $students[1],
        ];
    }

    private function grantScopedPermission(User $user, int $institutionId, int $branchId, string $roleSlug): void
    {
        $now = now();

        $roleId = DB::table('roles')->insertGetId([
            'name' => ucfirst($roleSlug),
            'slug' => $roleSlug.'-'.uniqid(),
            'scope' => 'branch',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $permissionId = DB::table('permissions')->where('slug', 'students.view')->value('id');

        if (!$permissionId) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => 'View students',
                'slug' => 'students.view',
                'module' => 'students',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('role_permissions')->insert([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role_id' => $roleId,
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
