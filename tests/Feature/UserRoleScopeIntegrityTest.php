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

    public function test_database_rejects_direct_role_assignment_with_mismatched_scope(): void
    {
        $scope = $this->school();
        $user = User::factory()->create();
        $role = $this->role('platform');

        try {
            DB::table('user_roles')->insert([
                'user_id' => $user->id,
                'role_id' => $role->id,
                'institution_id' => $scope['institution'],
                'branch_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            self::fail('يجب أن تمنع قاعدة البيانات إسناد دور المنصة بنطاق مؤسسة.');
        } catch (\\Illuminate\\Database\\QueryException) {
            $this->assertDatabaseCount('user_roles', 0);
        }
    }

    public function test_database_prevents_scope_changes_that_invalidate_existing_role_assignments(): void
    {
        $scope = $this->school();
        $user = User::factory()->create();
        $role = $this->role('branch');

        $user->roles()->attach($role->id, [
            'institution_id' => $scope['institution'],
            'branch_id' => $scope['branch'],
        ]);

        try {
            DB::table('user_roles')->where('user_id', $user->id)->update(['branch_id' => null]);
            self::fail('يجب منع تعديل نطاق إسناد الدور مباشرة بما يخالف نوع الدور.');
        } catch (\\Illuminate\\Database\\QueryException) {
            $this->assertDatabaseHas('user_roles', [
                'user_id' => $user->id,
                'role_id' => $role->id,
                'branch_id' => $scope['branch'],
            ]);
        }

        try {
            DB::table('roles')->where('id', $role->id)->update(['scope' => 'institution']);
            self::fail('يجب منع تغيير نطاق الدور بما يبطل الإسنادات الموجودة.');
        } catch (\\Illuminate\\Database\\QueryException) {
            self::assertSame('branch', DB::table('roles')->where('id', $role->id)->value('scope'));
        }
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
