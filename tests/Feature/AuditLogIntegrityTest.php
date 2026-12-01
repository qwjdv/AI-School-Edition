<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AuditLogIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_logs_cannot_be_updated_or_deleted(): void
    {
        $institutionId = DB::table('institutions')->insertGetId([
            'name' => 'Audit Integrity School',
            'code' => 'AUD-'.uniqid(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchId = DB::table('branches')->insertGetId([
            'institution_id' => $institutionId,
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $studentId = DB::table('students')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'student_no' => 'AUD-STUDENT',
            'full_name' => 'Audit Student',
            'gender' => 'male',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $actor = User::factory()->create();
        $log = app(AuditLogService::class)->record(
            Student::query()->findOrFail($studentId),
            'student.updated',
            $actor,
            [],
            ['status' => 'active'],
            $institutionId,
            $branchId
        );

        $log->event = 'student.deleted';
        try {
            $log->save();
            self::fail('يجب منع تعديل سجل التدقيق عبر Eloquent.');
        } catch (ValidationException) {
            self::assertSame('student.updated', $log->fresh()->event);
        }

        try {
            DB::table('audit_logs')->where('id', $log->id)->update(['event' => 'student.deleted']);
            self::fail('يجب أن تمنع قاعدة البيانات تعديل سجل التدقيق مباشرة.');
        } catch (QueryException) {
            $this->assertDatabaseHas('audit_logs', ['id' => $log->id, 'event' => 'student.updated']);
        }

        try {
            $log->delete();
            self::fail('يجب منع حذف سجل التدقيق عبر Eloquent.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('audit_logs', ['id' => $log->id]);
        }

        try {
            DB::table('audit_logs')->where('id', $log->id)->delete();
            self::fail('يجب أن تمنع قاعدة البيانات حذف سجل التدقيق مباشرة.');
        } catch (QueryException) {
            $this->assertDatabaseHas('audit_logs', ['id' => $log->id]);
        }

        $actor->delete();
        $this->assertDatabaseHas('audit_logs', [
            'id' => $log->id,
            'actor_user_id' => null,
        ]);
    }


    public function test_audit_references_only_allow_nullification_and_foreign_key_deletion(): void
    {
        $institutionId = DB::table('institutions')->insertGetId([
            'name' => 'Audit Reference School',
            'code' => 'AUD-REF-'.uniqid(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherInstitutionId = DB::table('institutions')->insertGetId([
            'name' => 'Other Audit School',
            'code' => 'AUD-OTHER-'.uniqid(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchId = DB::table('branches')->insertGetId([
            'institution_id' => $institutionId,
            'name' => 'Audit Branch',
            'code' => 'AUD-BR',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherBranchId = DB::table('branches')->insertGetId([
            'institution_id' => $otherInstitutionId,
            'name' => 'Other Audit Branch',
            'code' => 'AUD-OTHER-BR',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $actor = User::factory()->create();
        $otherActor = User::factory()->create();

        $logId = DB::table('audit_logs')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'actor_user_id' => $actor->id,
            'event' => 'student.updated',
            'auditable_type' => Student::class,
            'auditable_id' => 999999,
            'occurred_at' => now(),
        ]);

        foreach ([
            'institution_id' => $otherInstitutionId,
            'branch_id' => $otherBranchId,
            'actor_user_id' => $otherActor->id,
        ] as $column => $replacement) {
            try {
                DB::table('audit_logs')->where('id', $logId)->update([$column => $replacement]);
                self::fail("يجب منع إعادة ربط مرجع سجل التدقيق: {$column}.");
            } catch (QueryException) {
                $this->assertDatabaseHas('audit_logs', [
                    'id' => $logId,
                    $column => match ($column) {
                        'institution_id' => $institutionId,
                        'branch_id' => $branchId,
                        'actor_user_id' => $actor->id,
                    },
                ]);
            }
        }

        DB::table('branches')->where('id', $branchId)->delete();
        $this->assertDatabaseHas('audit_logs', [
            'id' => $logId,
            'institution_id' => $institutionId,
            'branch_id' => null,
            'actor_user_id' => $actor->id,
        ]);

        DB::table('institutions')->where('id', $institutionId)->delete();
        $actor->delete();

        $this->assertDatabaseHas('audit_logs', [
            'id' => $logId,
            'institution_id' => null,
            'branch_id' => null,
            'actor_user_id' => null,
        ]);
    }


    public function test_audit_service_rejects_cross_institution_context_and_derives_subject_scope(): void
    {
        $institutionId = DB::table('institutions')->insertGetId([
            'name' => 'Subject Institution',
            'code' => 'SUB-'.uniqid(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchId = DB::table('branches')->insertGetId([
            'institution_id' => $institutionId,
            'name' => 'Subject Branch',
            'code' => 'SUB-BR',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherInstitutionId = DB::table('institutions')->insertGetId([
            'name' => 'Other Subject Institution',
            'code' => 'OTHER-SUB-'.uniqid(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherBranchId = DB::table('branches')->insertGetId([
            'institution_id' => $otherInstitutionId,
            'name' => 'Other Subject Branch',
            'code' => 'OTHER-SUB-BR',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $studentId = DB::table('students')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'student_no' => 'SUBJECT-'.uniqid(),
            'full_name' => 'Scoped Audit Student',
            'gender' => 'male',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $student = Student::query()->findOrFail($studentId);
        $service = app(AuditLogService::class);

        try {
            $service->record(
                $student,
                'student.updated',
                null,
                [],
                [],
                $otherInstitutionId,
                $otherBranchId
            );
            self::fail('يجب رفض تسجيل حدث الطالب ضمن مؤسسة وفرع مختلفين.');
        } catch (\\InvalidArgumentException) {
            self::assertDatabaseCount('audit_logs', 0);
        }

        $log = $service->record($student, 'student.updated');

        $this->assertDatabaseHas('audit_logs', [
            'id' => $log->id,
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'actor_user_id' => null,
        ]);
    }
}
