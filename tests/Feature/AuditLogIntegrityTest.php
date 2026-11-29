<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Student;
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
}
