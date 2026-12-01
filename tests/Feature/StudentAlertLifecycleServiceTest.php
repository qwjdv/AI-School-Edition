<?php

namespace Tests\Feature;

use App\Models\Staff;
use App\Models\StudentAlert;
use App\Models\User;
use App\Services\StudentAlertLifecycleService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StudentAlertLifecycleServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_acknowledgement_records_one_event_and_one_audit_entry(): void
    {
        $scope = $this->alertScope();
        $actor = User::factory()->create();

        $result = app(StudentAlertLifecycleService::class)->acknowledge(
            $scope['alert'],
            $actor->id
        );

        app(StudentAlertLifecycleService::class)->acknowledge(
            $result,
            $actor->id
        );

        $this->assertSame('acknowledged', $result->fresh()->status);
        $this->assertDatabaseHas('student_alert_events', [
            'alert_id' => $result->id,
            'event_type' => 'acknowledged',
            'from_status' => 'new',
            'to_status' => 'acknowledged',
            'actor_user_id' => $actor->id,
        ]);
        $this->assertDatabaseCount('student_alert_events', 1);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_resolving_an_alert_records_resolution_actor_and_history(): void
    {
        $scope = $this->alertScope();
        $actor = User::factory()->create();

        $result = app(StudentAlertLifecycleService::class)->resolve(
            $scope['alert'],
            $actor->id,
            'تمت معالجة الحالة'
        );

        $this->assertSame('resolved', $result->fresh()->status);
        $this->assertSame($actor->id, $result->fresh()->resolved_by);
        $this->assertNotNull($result->fresh()->resolved_at);
        $this->assertDatabaseHas('student_alert_events', [
            'alert_id' => $result->id,
            'event_type' => 'resolved',
            'from_status' => 'new',
            'to_status' => 'resolved',
            'actor_user_id' => $actor->id,
            'note' => 'تمت معالجة الحالة',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'student_alert.resolved',
        ]);
    }

    public function test_dismiss_and_reopen_preserve_the_full_transition_history(): void
    {
        $scope = $this->alertScope();
        $actor = User::factory()->create();
        $service = app(StudentAlertLifecycleService::class);

        $dismissed = $service->dismiss($scope['alert'], $actor->id, 'غير مطلوب');
        $this->assertSame('dismissed', $dismissed->fresh()->status);

        $reopened = $service->reopen($dismissed, $actor->id, 'إعادة فتح الحالة');

        $this->assertSame('new', $reopened->fresh()->status);
        $this->assertNull($reopened->fresh()->resolved_at);
        $this->assertNull($reopened->fresh()->resolved_by);
        $this->assertNull($reopened->fresh()->acknowledged_at);
        $this->assertNull($reopened->fresh()->acknowledged_by);
        $this->assertNull($reopened->fresh()->read_at);
        $this->assertDatabaseCount('student_alert_events', 2);
        $this->assertDatabaseHas('student_alert_events', [
            'alert_id' => $reopened->id,
            'event_type' => 'dismissed',
            'to_status' => 'dismissed',
        ]);
        $this->assertDatabaseHas('student_alert_events', [
            'alert_id' => $reopened->id,
            'event_type' => 'reopened',
            'from_status' => 'dismissed',
            'to_status' => 'new',
        ]);
    }

    public function test_mark_read_is_idempotent_and_does_not_change_alert_status(): void
    {
        $scope = $this->alertScope();
        $actor = User::factory()->create();
        $service = app(StudentAlertLifecycleService::class);

        $service->markRead($scope['alert'], $actor->id);
        $service->markRead($scope['alert']->fresh(), $actor->id);

        $this->assertSame('new', $scope['alert']->fresh()->status);
        $this->assertNotNull($scope['alert']->fresh()->read_at);
        $this->assertDatabaseCount('student_alert_events', 1);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_invalid_transition_is_rejected_without_adding_history(): void
    {
        $scope = $this->alertScope();
        $actor = User::factory()->create();
        $service = app(StudentAlertLifecycleService::class);

        $resolved = $service->resolve($scope['alert'], $actor->id);

        try {
            $service->acknowledge($resolved, $actor->id);
            self::fail('لا يجوز الإقرار بتنبيه مغلق.');
        } catch (ValidationException) {
            self::assertSame('resolved', $resolved->fresh()->status);
            self::assertSame(1, DB::table('student_alert_events')->count());
            self::assertSame(1, DB::table('audit_logs')->count());
        }
    }

    public function test_alert_event_history_cannot_be_updated_directly(): void
    {
        $scope = $this->alertScope();
        $actor = User::factory()->create();
        app(StudentAlertLifecycleService::class)->acknowledge($scope['alert'], $actor->id);
        $eventId = DB::table('student_alert_events')
            ->where('alert_id', $scope['alert']->id)
            ->value('id');

        $this->expectException(QueryException::class);

        DB::table('student_alert_events')
            ->where('id', $eventId)
            ->update(['note' => 'tampered']);
    }

    public function test_alert_event_history_cannot_be_deleted_directly(): void
    {
        $scope = $this->alertScope();
        $actor = User::factory()->create();
        app(StudentAlertLifecycleService::class)->acknowledge($scope['alert'], $actor->id);
        $eventId = DB::table('student_alert_events')
            ->where('alert_id', $scope['alert']->id)
            ->value('id');

        $this->expectException(QueryException::class);

        DB::table('student_alert_events')->where('id', $eventId)->delete();
    }

    public function test_alert_cannot_be_deleted_directly(): void
    {
        $scope = $this->alertScope();

        $this->expectException(QueryException::class);

        DB::table('student_alerts')->where('id', $scope['alert']->id)->delete();
    }

    public function test_assignment_requires_an_active_branch_staff_account_with_alert_permission(): void
    {
        $scope = $this->alertScope();
        $actor = User::factory()->create();
        $assignee = User::factory()->create();
        $timestamp = now()->toDateTimeString();

        Staff::create([
            'user_id' => $assignee->id,
            'institution_id' => $scope['institution_id'],
            'branch_id' => $scope['branch_id'],
            'job_title' => 'Student Counselor',
            'employment_status' => 'active',
        ]);

        $roleId = DB::table('roles')->insertGetId([
            'name' => 'Student Counselor',
            'slug' => 'student_counselor',
            'scope' => 'branch',
            'is_active' => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $permissionId = DB::table('permissions')->insertGetId([
            'name' => 'View student alerts',
            'slug' => 'alerts.view',
            'module' => 'student_success',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        DB::table('role_permissions')->insert([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        DB::table('user_roles')->insert([
            'user_id' => $assignee->id,
            'role_id' => $roleId,
            'institution_id' => $scope['institution_id'],
            'branch_id' => $scope['branch_id'],
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $result = app(StudentAlertLifecycleService::class)->assign(
            $scope['alert'],
            $assignee->id,
            $actor->id
        );

        $this->assertSame($assignee->id, $result->fresh()->assigned_to);
        $this->assertDatabaseHas('student_alert_events', [
            'alert_id' => $result->id,
            'event_type' => 'assigned',
            'actor_user_id' => $actor->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'student_alert.assigned',
        ]);
    }

    private function alertScope(): array
    {
        $timestamp = now()->toDateTimeString();

        $institutionId = DB::table('institutions')->insertGetId([
            'name' => 'Alert Lifecycle School',
            'code' => 'AL-'.uniqid(),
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

        $studentId = DB::table('students')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'student_no' => 'AL-ST-'.uniqid(),
            'full_name' => 'Alert Lifecycle Student',
            'gender' => 'male',
            'status' => 'active',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $alert = StudentAlert::create([
            'student_id' => $studentId,
            'category' => 'general_risk',
            'severity' => 'warning',
            'title' => 'متابعة الطالب',
            'message' => 'تنبيه للاختبار',
            'status' => 'new',
            'dedupe_key' => 'alert-lifecycle-'.uniqid(),
            'detected_at' => $timestamp,
        ]);

        return [
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'alert' => $alert,
        ];
    }
}
