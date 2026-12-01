<?php

namespace Tests\\Feature;

use App\\Models\\Student;
use App\\Models\\User;
use App\\Services\\StudentAccessService;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use Tests\\TestCase;

class StudentAccessRolePermissionIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_without_requested_permission_cannot_broaden_teacher_access(): void
    {
        $now = now();
        $institutionId = DB::table('institutions')->insertGetId([
            'name' => 'Role Permission School',
            'code' => 'ROLE-'.uniqid(),
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $branchId = DB::table('branches')->insertGetId([
            'institution_id' => $institutionId,
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $yearId = DB::table('academic_years')->insertGetId([
            'institution_id' => $institutionId,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'is_current' => true,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $classId = DB::table('classes')->insertGetId([
            'institution_id' => $institutionId,
            'name' => 'Grade 1',
            'code' => 'G1',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $sectionId = DB::table('sections')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'class_id' => $classId,
            'academic_year_id' => $yearId,
            'name' => 'A',
            'capacity' => 30,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $studentId = DB::table('students')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'student_no' => 'ST-ROLE-1',
            'full_name' => 'Role Permission Student',
            'gender' => 'male',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('enrollments')->insert([
            'student_id' => $studentId,
            'branch_id' => $branchId,
            'section_id' => $sectionId,
            'academic_year_id' => $yearId,
            'enrollment_date' => '2026-09-01',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $user = User::factory()->create();
        $teacherRoleId = DB::table('roles')->insertGetId([
            'name' => 'Teacher',
            'slug' => 'teacher',
            'scope' => 'branch',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $unrelatedRoleId = DB::table('roles')->insertGetId([
            'name' => 'Unrelated Branch Role',
            'slug' => 'unrelated-branch-role',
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
            'role_id' => $teacherRoleId,
            'permission_id' => $permissionId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        foreach ([$teacherRoleId, $unrelatedRoleId] as $roleId) {
            DB::table('user_roles')->insert([
                'user_id' => $user->id,
                'role_id' => $roleId,
                'institution_id' => $institutionId,
                'branch_id' => $branchId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        DB::table('staff')->insert([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'user_id' => $user->id,
            'job_title' => 'Teacher',
            'employment_status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        self::assertFalse(
            app(StudentAccessService::class)->canAccess(
                $user,
                Student::findOrFail($studentId),
                'students.view'
            )
        );
    }
}
