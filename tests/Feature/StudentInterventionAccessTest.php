<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\StudentIntervention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StudentInterventionAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_intervention_model_rejects_invalid_lifecycle_dates_and_fields(): void
    {
        $scope = $this->schoolScope();
        $student = $this->student($scope['institution'], $scope['branch']);

        foreach ([
            [
                'student_id' => $student,
                'intervention_type' => 'academic_support',
                'title' => 'Due before plan',
                'status' => 'planned',
                'effectiveness' => 'unknown',
                'planned_at' => '2026-12-10 09:00:00',
                'due_at' => '2026-12-09 09:00:00',
            ],
            [
                'student_id' => $student,
                'intervention_type' => 'academic_support',
                'title' => 'Missing start timestamp',
                'status' => 'in_progress',
                'effectiveness' => 'unknown',
            ],
            [
                'student_id' => $student,
                'intervention_type' => 'academic_support',
                'title' => 'Missing outcome',
                'status' => 'completed',
                'effectiveness' => 'effective',
                'started_at' => now(),
                'completed_at' => now(),
            ],
        ] as $invalid) {
            try {
                StudentIntervention::create($invalid);
                self::fail('يجب رفض بيانات التدخل غير المتسقة.');
            } catch (ValidationException) {
                $this->assertDatabaseCount('student_interventions', 0);
            }
        }
    }

    public function test_branch_scoped_user_cannot_view_interventions_in_another_branch(): void
    {
        $scope = $this->schoolScope();
        $otherBranch = $this->branch($scope['institution'], 'OTHER');
        $user = User::factory()->create();
        $this->assignRole($user, $scope, ['interventions.view', 'interventions.manage']);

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

    public function test_parent_with_risk_view_permission_cannot_view_internal_interventions(): void
    {
        $scope = $this->schoolScope();
        $user = User::factory()->create();
        $now = now();

        $roleId = DB::table('roles')->insertGetId([
            'name' => 'Parent',
            'slug' => 'parent',
            'scope' => 'institution',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $permissionId = DB::table('permissions')->insertGetId([
            'name' => 'View risk',
            'slug' => 'risk.view',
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
        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role_id' => $roleId,
            'institution_id' => $scope['institution'],
            'branch_id' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $guardianId = DB::table('guardians')->insertGetId([
            'institution_id' => $scope['institution'],
            'user_id' => $user->id,
            'full_name' => 'Parent User',
            'phone' => '700000000',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $studentId = $this->student($scope['institution'], $scope['branch']);
        DB::table('guardian_student')->insert([
            'institution_id' => $scope['institution'],
            'student_id' => $studentId,
            'guardian_id' => $guardianId,
            'relationship' => 'parent',
            'is_primary' => true,
            'can_receive_notifications' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $interventionId = DB::table('student_interventions')->insertGetId([
            'student_id' => $studentId,
            'intervention_type' => 'counseling',
            'title' => 'Internal counseling notes',
            'status' => 'planned',
            'effectiveness' => 'unknown',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->actingAs($user)
            ->getJson(route('student-interventions.show', $interventionId))
            ->assertForbidden();
    }

    public function test_user_without_intervention_manage_permission_cannot_create_intervention(): void
    {
        $scope = $this->schoolScope();
        $user = User::factory()->create();
        $this->assignRole($user, $scope, ['interventions.view']);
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
        $this->assignRole($user, $scope, ['interventions.view', 'interventions.manage']);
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

    public function test_completed_intervention_is_recorded_on_alert_without_auto_resolving_it(): void
    {
        $scope = $this->schoolScope();
        $user = User::factory()->create();
        $this->assignRole($user, $scope, ['interventions.view', 'interventions.manage']);
        $student = $this->student($scope['institution'], $scope['branch']);
        $now = now();

        $alert = DB::table('student_alerts')->insertGetId([
            'student_id' => $student,
            'category' => 'general_risk',
            'severity' => 'warning',
            'title' => 'Academic follow-up',
            'message' => 'Student needs support.',
            'status' => 'new',
            'detected_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $intervention = DB::table('student_interventions')->insertGetId([
            'student_id' => $student,
            'alert_id' => $alert,
            'intervention_type' => 'academic_support',
            'title' => 'Mathematics support',
            'status' => 'planned',
            'effectiveness' => 'unknown',
            'created_by' => $user->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->actingAs($user)
            ->postJson(route('student-interventions.start', $intervention))
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        $this->postJson(route('student-interventions.complete', $intervention), [
            'outcome' => 'The student improved in the follow-up assessment.',
            'effectiveness' => 'effective',
        ])->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertDatabaseHas('student_alerts', [
            'id' => $alert,
            'status' => 'in_progress',
        ]);
        $this->assertDatabaseHas('student_alert_events', [
            'alert_id' => $alert,
            'actor_user_id' => $user->id,
            'event_type' => 'comment_added',
            'from_status' => 'in_progress',
            'to_status' => 'in_progress',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $user->id,
            'event' => 'student_intervention.completed',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $user->id,
            'event' => 'student_alert.intervention_completed',
        ]);
    }

    public function test_cancelling_one_intervention_keeps_alert_in_progress_when_another_is_active(): void
    {
        $scope = $this->schoolScope();
        $user = User::factory()->create();
        $this->assignRole($user, $scope, ['interventions.view', 'interventions.manage']);
        $student = $this->student($scope['institution'], $scope['branch']);
        $now = now();

        $alert = DB::table('student_alerts')->insertGetId([
            'student_id' => $student,
            'category' => 'general_risk',
            'severity' => 'warning',
            'title' => 'Academic follow-up',
            'message' => 'Student needs support.',
            'status' => 'in_progress',
            'detected_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $interventions = collect(['First follow-up', 'Second follow-up'])->map(
            fn ($title) => DB::table('student_interventions')->insertGetId([
                'student_id' => $student,
                'alert_id' => $alert,
                'intervention_type' => 'academic_support',
                'title' => $title,
                'status' => 'in_progress',
                'effectiveness' => 'unknown',
                'created_by' => $user->id,
                'started_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ])
        );

        $this->actingAs($user)
            ->postJson(route('student-interventions.cancel', $interventions->first()))
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseHas('student_alerts', [
            'id' => $alert,
            'status' => 'in_progress',
        ]);
        $this->assertDatabaseMissing('student_alert_events', [
            'alert_id' => $alert,
            'event_type' => 'status_changed',
            'from_status' => 'in_progress',
            'to_status' => 'acknowledged',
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
