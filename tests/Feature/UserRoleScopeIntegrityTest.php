<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UserRoleScopeIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_platform_institution_and_branch_role_scopes_can_be_assigned(): void
    {
        $scope = $this->school();
        $user = User::factory()->create();

        $platform = $this->role('platform');
        $institution = $this->role('institution');
        $branch = $this->role('branch');

        $user->roles()->attach($platform->id);
        $user->roles()->attach($institution->id, ['institution_id' => $scope['institution']]);
        $user->roles()->attach($branch->id, [
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
        ]);

        self::assertSame(3, $user->roles()->count());
    }

    public function test_platform_role_rejects_institution_or_branch_scope(): void
    {
        $scope = $this->school();
        $user = User::factory()->create();
        $role = $this->role('platform');

        $this->expectException(ValidationException::class);
        $user->roles()->attach($role->id, ['institution_id' => $scope['institution']]);
    }

    public function test_branch_role_rejects_a_branch_from_another_institution(): void
    {
        $scope = $this->school();
        $otherInstitution = DB::table('institutions')->insertGetId([
            'name' => 'Other Institution',
            'code' => 'OTHER-'.uniqid(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherBranch = DB::table('branches')->insertGetId([
            'institution_id' => $otherInstitution,
            'name' => 'Other Branch',
            'code' => 'OTHER',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = User::factory()->create();
        $role = $this->role('branch');

        $this->expectException(ValidationException::class);
        $user->roles()->attach($role->id, [
            'institution_id' => $scope['institution'],
            'branch_id' => $otherBranch,
        ]);
    }

    public function test_institution_role_rejects_branch_scope(): void
    {
        $scope = $this->school();
        $user = User::factory()->create();
        $role = $this->role('institution');

        $this->expectException(ValidationException::class);
        $user->roles()->attach($role->id, [
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
        ]);
    }

    private function role(string $scope): Role
    {
        return Role::create([
            'name' => ucfirst($scope).' Role',
            'slug' => $scope.'-'.uniqid(),
            'scope' => $scope,
            'is_active' => true,
        ]);
    }

    private function school(): array
    {
        $institution = DB::table('institutions')->insertGetId([
            'name' => 'Role Scope School',
            'code' => 'RS-'.uniqid(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branch = DB::table('branches')->insertGetId([
            'institution_id' => $institution,
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact('institution', 'branch');
    }
}
