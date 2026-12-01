<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\StudentAlertQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentAlertQueryVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_alert_permission_sees_no_alerts(): void
    {
        $scope = $this->createAlertScope();
        $user = User::factory()->create();

        $this->assertSame(
            0,
            app(StudentAlertQueryService::class)->forUser($user)->count()
        );
    }

    public function test_teacher_without_active_staff_record_sees_no_alerts(): void
    {
        $scope = $this->createAlertScope();
        $user = User::factory()->create();
        $now = now();

        $roleId = DB::table('roles')->insertGetId([
            'name' => 'Teacher',
            'slug' => 'teacher',
            'scope' => 'branch',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $permissionId = DB::table('permissions')->insertGetId([
            'name' => 'View alerts',
            'slug' => 'alerts.view',
            'module' => 'alerts',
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
            'institution_id' => $scope['institution_id'],
            'branch_id' => $scope['branch_id'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertSame(
            0,
            app(StudentAlertQueryService::class)->forUser($user)->count()
        );
    }

    private function createAlertScope(): array
    {
        $now = now();
        $institutionId = DB::table('institutions')->insertGetId([
            'name' => 'Alert Visibility School',
            'code' => 'AV-'.uniqid(),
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
        $studentId = DB::table('students')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'student_no' => 'AV-ST-'.uniqid(),
            'full_name' => 'Visibility Test Student',
            'gender' => 'male',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('student_alerts')->insert([
            'student_id' => $studentId,
            'category' => 'general_risk',
            'severity' => 'warning',
            'title' => 'Visibility test alert',
            'message' => 'Must not leak to unauthorized users',
            'status' => 'new',
            'detected_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return [
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'student_id' => $studentId,
        ];
    }
}
