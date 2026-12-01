<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Services\StudentAccessService;
use App\Services\StudentAlertQueryService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentAccountAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_role_can_access_only_the_student_profile_linked_to_its_account(): void
    {
        $scope = $this->schoolScope();
        $user = User::factory()->create();
        $this->assignStudentRole($user, $scope['institution'], ['students.view']);

        $ownStudent = $this->student($scope, $user->id, 'ST-OWN');
        $otherStudent = $this->student($scope, null, 'ST-OTHER');

        $access = app(StudentAccessService::class);

        $this->assertTrue($access->canAccess($user, Student::findOrFail($ownStudent), 'students.view'));
        $this->assertFalse($access->canAccess($user, Student::findOrFail($otherStudent), 'students.view'));
    }

    public function test_student_role_without_a_linked_student_profile_is_denied(): void
    {
        $scope = $this->schoolScope();
        $user = User::factory()->create();
        $this->assignStudentRole($user, $scope['institution'], ['students.view']);
        $student = $this->student($scope, null, 'ST-UNLINKED');

        $this->assertFalse(
            app(StudentAccessService::class)->canAccess(
                $user,
                Student::findOrFail($student),
                'students.view'
            )
        );
    }

    public function test_student_alert_query_returns_only_alerts_for_the_linked_student(): void
    {
        $scope = $this->schoolScope();
        $user = User::factory()->create();
        $this->assignStudentRole($user, $scope['institution'], ['alerts.view']);

        $ownStudent = $this->student($scope, $user->id, 'ST-ALERT-OWN');
        $otherStudent = $this->student($scope, null, 'ST-ALERT-OTHER');
        $ownAlert = $this->alert($ownStudent);
        $this->alert($otherStudent);

        $visibleIds = app(StudentAlertQueryService::class)
            ->forUser($user)
            ->pluck('student_alerts.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->assertSame([$ownAlert], $visibleIds);
    }

    public function test_student_account_is_unique_within_an_institution_but_can_be_reused_across_institutions(): void
    {
        $firstScope = $this->schoolScope();
        $secondScope = $this->schoolScope();
        $user = User::factory()->create();

        $this->student($firstScope, $user->id, 'ST-FIRST-INSTITUTION');

        $this->expectException(QueryException::class);
        $this->student($firstScope, $user->id, 'ST-DUPLICATE-INSTITUTION');
    }

    public function test_student_account_can_have_a_profile_in_a_different_institution(): void
    {
        $firstScope = $this->schoolScope();
        $secondScope = $this->schoolScope();
        $user = User::factory()->create();

        $firstStudent = $this->student($firstScope, $user->id, 'ST-FIRST-INSTITUTION');
        $secondStudent = $this->student($secondScope, $user->id, 'ST-SECOND-INSTITUTION');

        $this->assertDatabaseHas('students', ['id' => $firstStudent, 'user_id' => $user->id]);
        $this->assertDatabaseHas('students', ['id' => $secondStudent, 'user_id' => $user->id]);
    }

    public function test_deleting_a_student_user_account_preserves_the_student_record(): void
    {
        $scope = $this->schoolScope();
        $user = User::factory()->create();
        $studentId = $this->student($scope, $user->id, 'ST-ACCOUNT-DELETE');

        DB::table('users')->where('id', $user->id)->delete();

        $this->assertDatabaseHas('students', [
            'id' => $studentId,
            'user_id' => null,
        ]);
    }

    public function test_operations_roles_and_permissions_are_seeded_idempotently(): void
    {
        app(RolesAndPermissionsSeeder::class)->run();
        app(RolesAndPermissionsSeeder::class)->run();

        foreach (['admin_staff', 'transport_officer', 'library_officer', 'student'] as $slug) {
            $this->assertDatabaseHas('roles', ['slug' => $slug]);
        }

        $transport = Role::query()->where('slug', 'transport_officer')->firstOrFail();
        $library = Role::query()->where('slug', 'library_officer')->firstOrFail();
        $student = Role::query()->where('slug', 'student')->firstOrFail();

        $this->assertSame('branch', $transport->scope);
        $this->assertSame('branch', $library->scope);
        $this->assertSame('institution', $student->scope);

        $this->assertTrue($transport->permissions()->where('slug', 'transport.assign')->exists());
        $this->assertTrue($library->permissions()->where('slug', 'library.loans.manage')->exists());
        $this->assertTrue($student->permissions()->where('slug', 'alerts.view')->exists());

        $this->assertSame(1, DB::table('roles')->where('slug', 'transport_officer')->count());
        $this->assertSame(1, DB::table('permissions')->where('slug', 'transport.assign')->count());
    }

    private function schoolScope(): array
    {
        $timestamp = now()->toDateTimeString();

        $institutionId = DB::table('institutions')->insertGetId([
            'name' => 'Student Account School',
            'code' => 'SA-'.uniqid(),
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

        return [
            'institution' => $institutionId,
            'branch' => $branchId,
        ];
    }

    private function student(array $scope, ?int $userId, string $number): int
    {
        $timestamp = now()->toDateTimeString();

        return DB::table('students')->insertGetId([
            'user_id' => $userId,
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
            'student_no' => $number,
            'full_name' => $number,
            'gender' => 'male',
            'status' => 'active',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    private function assignStudentRole(User $user, int $institutionId, array $permissionSlugs): void
    {
        $timestamp = now()->toDateTimeString();

        $roleId = DB::table('roles')->insertGetId([
            'name' => 'Student',
            'slug' => 'student',
            'scope' => 'institution',
            'is_active' => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        foreach ($permissionSlugs as $slug) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => $slug,
                'slug' => $slug,
                'module' => 'students',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

            DB::table('role_permissions')->insert([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }

        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role_id' => $roleId,
            'institution_id' => $institutionId,
            'branch_id' => null,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    private function alert(int $studentId): int
    {
        $timestamp = now()->toDateTimeString();

        return DB::table('student_alerts')->insertGetId([
            'student_id' => $studentId,
            'category' => 'general_risk',
            'severity' => 'warning',
            'title' => 'Student alert',
            'message' => 'Student alert message',
            'status' => 'new',
            'detected_at' => $timestamp,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }
}
