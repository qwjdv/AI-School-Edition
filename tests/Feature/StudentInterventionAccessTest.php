<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentInterventionAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_scoped_user_cannot_view_interventions_in_another_branch(): void
    {
        $scope = $this->schoolScope();
        $otherBranch = $this->branch($scope['institution'], 'OTHER');
        $user = User::factory()->create();
        $this->assignRole($user, $scope, ['risk.view', 'risk.review']);

        $student = $this->student($scope['institution'], $otherBranch);
        $intervention = DB::table('student_interventions')->insertGetId([
            'student_id' => $student,
            'intervention_type' => 'academic_support',
            'title' => 'Restricted intervention',
            'status' => 'planned',
            'effectiveness' => 'unknown',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->getJson(route('student-interventions.show', $intervention))
            ->assertForbidden();
    }

    public function test_user_without_risk_review_permission_cannot_create_intervention(): void
    {
        $scope = $this->schoolScope();
        $user = User::factory()->create();
        $this->assignRole($user, $scope, ['risk.view']);
        $student = $this->student($scope['institution'], $scope['branch']);

        $this->actingAs($user)
            ->postJson(route('students.interventions.store', $student), [
                'intervention_type' => 'academic_support',
                'title' => 'Unauthorized intervention',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('student_interventions', 0);
    }

    public function test_scoped_counselor_can_create_intervention_and_it_is_audited(): void
    {
        $scope = $this->schoolScope();
        $user = User::factory()->create();
        $this->assignRole($user, $scope, ['risk.view', 'risk.review']);
        $student = $this->student($scope['institution'], $scope['branch']);

        $this->actingAs($user)
            ->postJson(route('students.interventions.store', $student), [
                'intervention_type' => 'counseling',
                'title' => 'Student support meeting',
                'description' => 'Initial follow-up',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'planned')
            ->assertJsonPath('data.created_by', $user->id);

        $this->assertDatabaseHas('student_interventions', [
            'student_id' => $student,
            'created_by' => $user->id,
            'title' => 'Student support meeting',
            'status' => 'planned',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $user->id,
            'event' => 'student_intervention.created',
        ]);
    }

    private function schoolScope(): array
    {
        $institution = DB::table('institutions')->insertGetId([
            'name' => 'Intervention Access School',
            'code' => 'INT-'.uniqid(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'institution' => $institution,
            'branch' => $this->branch($institution, 'MAIN'),
        ];
    }

    private function branch(int $institutionId, string $code): int
    {
        return DB::table('branches')->insertGetId([
            'institution_id' => $institutionId,
            'name' => $code.' Branch',
            'code' => $code,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function student(int $institutionId, int $branchId): int
    {
        return DB::table('students')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'student_no' => 'ST-'.uniqid(),
            'full_name' => 'Intervention Test Student',
            'gender' => 'male',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assignRole(User $user, array $scope, array $permissions): void
    {
        $now = now();
        $roleId = DB::table('roles')->insertGetId([
            'name' => 'Student Counselor',
            'slug' => 'student-counselor-test',
            'scope' => 'branch',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ($permissions as $slug) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => $slug,
                'slug' => $slug,
                'module' => 'student_success',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('role_permissions')->insert([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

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
