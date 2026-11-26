<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\StudentAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentAccessScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_scoped_permission_cannot_access_students_in_another_branch(): void
    {
        $now = now();

        $institutionId = DB::table('institutions')->insertGetId([
            'name' => 'Access Test School',
            'code' => 'ACCESS-'.uniqid(),
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $branchIds = [];
        foreach (['A', 'B'] as $code) {
            $branchIds[] = DB::table('branches')->insertGetId([
                'institution_id' => $institutionId,
                'name' => 'Branch '.$code,
                'code' => $code,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $user = User::factory()->create();

        $roleId = DB::table('roles')->insertGetId([
            'name' => 'Branch Academic Officer',
            'slug' => 'branch-academic-officer-'.uniqid(),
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
            'institution_id' => $institutionId,
            'branch_id' => $branchIds[0],
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $students = [];
        foreach ($branchIds as $index => $branchId) {
            $students[] = DB::table('students')->insertGetId([
                'institution_id' => $institutionId,
                'branch_id' => $branchId,
                'student_no' => 'ST-'.($index + 1),
                'full_name' => 'Student '.($index + 1),
                'gender' => 'male',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $access = app(StudentAccessService::class);

        self::assertTrue(
            $access->canAccess($user, \App\Models\Student::findOrFail($students[0]), 'students.view')
        );
        self::assertFalse(
            $access->canAccess($user, \App\Models\Student::findOrFail($students[1]), 'students.view')
        );
    }
}
