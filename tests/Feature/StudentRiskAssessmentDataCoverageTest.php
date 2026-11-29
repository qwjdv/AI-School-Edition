<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\StudentRiskAssessment;
use App\Models\StudentAlert;
use App\Models\StudentAlertEvent;
use App\Models\TimetableEntry;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\StudentBehaviorRecord;
use App\Models\Term;
use App\Models\EnrollmentTransfer;
use App\Models\Exam;
use App\Models\Grade;
use App\Services\StudentRiskAssessmentService;
use App\Services\AcademicIntegrityService;
use App\Services\StudentInterventionService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StudentRiskAssessmentDataCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_behavior_only_evidence_does_not_classify_a_student_as_low_risk(): void
    {
        $now = now();

        $institutionId = DB::table('institutions')->insertGetId([
            'name' => 'Test School',
            'code' => 'TEST-'.uniqid(),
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

        $academicYearId = DB::table('academic_years')->insertGetId([
            'institution_id' => $institutionId,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'is_current' => false,
            'status' => 'planned',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $invalidYear = AcademicYear::query()->findOrFail($academicYearId);
        $invalidYear->end_date = '2026-08-31';
        try {
            $invalidYear->save();
            self::fail('يجب رفض سنة دراسية ينتهي تاريخها قبل تاريخ بدايتها.');
        } catch (ValidationException) {
            self::assertSame('2027-06-30', $invalidYear->fresh()->end_date->format('Y-m-d'));
        }

        $classId = DB::table('classes')->insertGetId([
            'institution_id' => $institutionId,
            'name' => 'Grade One',
            'code' => 'G1',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $sectionId = DB::table('sections')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'class_id' => $classId,
            'academic_year_id' => $academicYearId,
            'name' => 'A',
            'capacity' => 30,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $studentId = DB::table('students')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'student_no' => 'ST-001',
            'full_name' => 'Test Student',
            'gender' => 'male',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $enrollmentId = DB::table('enrollments')->insertGetId([
            'student_id' => $studentId,
            'branch_id' => $branchId,
            'section_id' => $sectionId,
            'academic_year_id' => $academicYearId,
            'enrollment_date' => '2026-09-01',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $otherStudentId = DB::table('students')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'student_no' => 'ST-ALERT-'.uniqid(),
            'full_name' => 'Another Alert Student',
            'gender' => 'female',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        try {
            StudentAlert::create([
                'student_id' => $otherStudentId,
                'enrollment_id' => $enrollmentId,
                'category' => 'general_risk',
                'severity' => 'warning',
                'title' => 'Invalid relationship',
                'message' => 'Test alert',
                'status' => 'new',
                'detected_at' => $now,
            ]);
            self::fail('يجب رفض تنبيه مرتبط بتسجيل طالب آخر.');
        } catch (ValidationException) {
            self::assertDatabaseCount('student_alerts', 0);
        }

        $validAlert = StudentAlert::create([
            'student_id' => $studentId,
            'enrollment_id' => $enrollmentId,
            'category' => 'attendance',
            'severity' => 'warning',
            'title' => 'Keep history',
            'message' => 'History must remain',
            'status' => 'new',
            'detected_at' => $now,
        ]);
        try {
            $validAlert->delete();
            self::fail('يجب منع حذف سجل التنبيه.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('student_alerts', ['id' => $validAlert->id]);
        }

        try {
            DB::table('student_alerts')->where('id', $validAlert->id)->delete();
            self::fail('يجب أن تمنع قاعدة البيانات حذف سجل التنبيه مباشرة.');
        } catch (QueryException) {
            $this->assertDatabaseHas('student_alerts', ['id' => $validAlert->id]);
        }

        $alertEvent = StudentAlertEvent::create([
            'alert_id' => $validAlert->id,
            'event_type' => 'created',
            'to_status' => 'new',
            'note' => 'Initial alert event',
            'occurred_at' => $now,
        ]);
        try {
            $alertEvent->delete();
            self::fail('يجب منع حذف أحداث سجل التنبيه.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('student_alert_events', ['id' => $alertEvent->id]);
        }

        $alertEvent->note = 'Changed event';
        try {
            $alertEvent->save();
            self::fail('يجب منع تعديل حدث محفوظ في سجل التنبيه.');
        } catch (ValidationException) {
            $this->assertSame('Initial alert event', $alertEvent->fresh()->note);
        }

        try {
            DB::table('student_alert_events')->where('id', $alertEvent->id)->update(['note' => 'Direct SQL update']);
            self::fail('يجب أن تمنع قاعدة البيانات تعديل أحداث التنبيه مباشرة.');
        } catch (QueryException) {
            $this->assertSame('Initial alert event', DB::table('student_alert_events')->where('id', $alertEvent->id)->value('note'));
        }

        try {
            DB::table('student_alert_events')->where('id', $alertEvent->id)->delete();
            self::fail('يجب أن تمنع قاعدة البيانات حذف أحداث التنبيه مباشرة.');
        } catch (QueryException) {
            $this->assertDatabaseHas('student_alert_events', ['id' => $alertEvent->id]);
        }

        $intervention = \App\Models\StudentIntervention::create([
            'student_id' => $studentId,
            'enrollment_id' => $enrollmentId,
            'intervention_type' => 'academic_support',
            'title' => 'Keep intervention history',
            'status' => 'planned',
            'effectiveness' => 'unknown',
        ]);
        try {
            $intervention->delete();
            self::fail('يجب منع حذف سجل التدخل.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('student_interventions', ['id' => $intervention->id]);
        }

        try {
            DB::table('student_interventions')->where('id', $intervention->id)->delete();
            self::fail('يجب أن تمنع قاعدة البيانات حذف سجل التدخل مباشرة.');
        } catch (QueryException) {
            $this->assertDatabaseHas('student_interventions', ['id' => $intervention->id]);
        }

        $transferTargetId = DB::table('sections')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'class_id' => $classId,
            'academic_year_id' => $academicYearId,
            'name' => 'Transfer Target',
            'capacity' => 30,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach (['2026-08-31', '2027-01-01'] as $invalidTransferDate) {
            try {
                EnrollmentTransfer::create([
                    'enrollment_id' => $enrollmentId,
                    'from_section_id' => $sectionId,
                    'to_section_id' => $transferTargetId,
                    'transfer_date' => $invalidTransferDate,
                ]);
                self::fail('يجب رفض انتقال بتاريخ قبل التسجيل أو مستقبلي.');
            } catch (ValidationException) {
                $this->assertDatabaseCount('enrollment_transfers', 0);
            }
        }

        $validAssessmentData = [
            'student_id' => $studentId,
            'enrollment_id' => $enrollmentId,
            'risk_level' => 'low',
            'risk_score' => 10,
            'confidence_score' => 50,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'model_version' => 'test',
            'assessed_at' => '2026-09-30 23:59:00',
        ];

        foreach ([
            array_merge($validAssessmentData, ['student_id' => $studentId + 999]),
            array_merge($validAssessmentData, ['risk_score' => 101]),
            array_merge($validAssessmentData, ['confidence_score' => 100.01]),
            array_merge($validAssessmentData, ['period_start' => '2026-10-01', 'period_end' => '2026-09-30']),
        ] as $invalidAssessment) {
            try {
                StudentRiskAssessment::create($invalidAssessment);
                self::fail('يجب رفض بيانات تقييم مخاطر غير متوافقة أو خارج النطاق.');
            } catch (ValidationException) {
                self::assertDatabaseCount('student_risk_assessments', 0);
            }
        }

        try {
            StudentBehaviorRecord::create([
                'student_id' => $studentId,
                'enrollment_id' => $enrollmentId,
                'category' => 'conduct_concern',
                'severity' => 'moderate',
                'title' => 'Before enrollment',
                'observed_at' => '2026-08-31 09:00:00',
            ]);
            self::fail('يجب منع تسجيل ملاحظة سلوكية قبل تاريخ تسجيل الطالب.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('student_behavior_records', ['title' => 'Before enrollment']);
        }

        try {
            StudentBehaviorRecord::create([
                'student_id' => $studentId,
                'enrollment_id' => $enrollmentId,
                'category' => 'conduct_concern',
                'severity' => 'moderate',
                'title' => 'Outside academic year',
                'observed_at' => '2027-07-01 09:00:00',
            ]);
            self::fail('يجب منع تسجيل ملاحظة سلوكية خارج السنة الدراسية.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('student_behavior_records', ['title' => 'Outside academic year']);
        }

        $nextSectionId = DB::table('sections')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'class_id' => $classId,
            'academic_year_id' => $academicYearId,
            'name' => 'B',
            'capacity' => 30,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('enrollment_transfers')->insert([
            'enrollment_id' => $enrollmentId,
            'branch_id' => $branchId,
            'academic_year_id' => $academicYearId,
            'from_section_id' => $sectionId,
            'to_section_id' => $nextSectionId,
            'transfer_date' => '2026-10-03',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('enrollments')
            ->where('id', $enrollmentId)
            ->update(['section_id' => $nextSectionId, 'updated_at' => $now]);

        DB::table('sections')->where('id', $nextSectionId)->update(['capacity' => 1]);
        $secondStudentId = DB::table('students')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'student_no' => 'ST-002',
            'full_name' => 'Second Student',
            'gender' => 'female',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        try {
            Enrollment::create([
                'student_id' => $secondStudentId,
                'section_id' => $nextSectionId,
                'academic_year_id' => $academicYearId,
                'enrollment_date' => '2026-10-04',
                'status' => 'active',
            ]);
            self::fail('يجب رفض تسجيل طالب جديد عندما تكون الشعبة ممتلئة.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('enrollments', [
                'student_id' => $secondStudentId,
                'academic_year_id' => $academicYearId,
            ]);
        }

        DB::table('student_behavior_records')->insert([
            'student_id' => $studentId,
            'enrollment_id' => $enrollmentId,
            'category' => 'conduct_concern',
            'severity' => 'moderate',
            'title' => 'Behavior observation',
            'observed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $assessment = app(StudentRiskAssessmentService::class)->assess(
            app(\App\Models\Enrollment::class)->findOrFail($enrollmentId),
            $now
        );

        self::assertSame('insufficient_data', $assessment->risk_level);
        self::assertGreaterThan(0, $assessment->risk_score);
        self::assertDatabaseHas('student_alerts', [
            'student_id' => $studentId,
            'enrollment_id' => $enrollmentId,
            'category' => 'missing_assessment',
        ]);

        try {
            $assessment->delete();
            self::fail('يجب منع حذف تقييم المخاطر المحفوظ.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('student_risk_assessments', ['id' => $assessment->id]);
        }

        try {
            DB::table('student_risk_assessments')->where('id', $assessment->id)->delete();
            self::fail('يجب أن تمنع قاعدة البيانات حذف تقييم المخاطر مباشرة.');
        } catch (QueryException) {
            $this->assertDatabaseHas('student_risk_assessments', ['id' => $assessment->id]);
        }

        // The linked enrollment must be inferred from the alert when omitted.
        $alertId = DB::table('student_alerts')
            ->where('enrollment_id', $enrollmentId)
            ->where('category', 'missing_assessment')
            ->value('id');
        $actor = User::factory()->create();

        app(StudentInterventionService::class)->create([
            'student_id' => $studentId,
            'alert_id' => $alertId,
            'intervention_type' => 'academic_support',
            'title' => 'Academic follow-up',
        ], $actor->id);

        self::assertDatabaseHas('student_interventions', [
            'student_id' => $studentId,
            'enrollment_id' => $enrollmentId,
            'alert_id' => $alertId,
        ]);

        DB::table('attendance_records')->insert([
            'enrollment_id' => $enrollmentId,
            'attendance_date' => '2026-10-01',
            'status' => 'present',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $savedAttendance = AttendanceRecord::query()
            ->where('enrollment_id', $enrollmentId)
            ->whereDate('attendance_date', '2026-10-01')
            ->firstOrFail();
        try {
            $savedAttendance->delete();
            self::fail('يجب منع حذف سجل حضور محفوظ.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('attendance_records', ['id' => $savedAttendance->id]);
        }

        try {
            DB::table('attendance_records')->where('id', $savedAttendance->id)->delete();
            self::fail('يجب أن تمنع قاعدة البيانات حذف سجل الحضور مباشرة.');
        } catch (QueryException) {
            $this->assertDatabaseHas('attendance_records', ['id' => $savedAttendance->id]);
        }

        try {
            AttendanceRecord::create([
                'enrollment_id' => $enrollmentId,
                'attendance_date' => '2027-07-01',
                'status' => 'present',
            ]);
            self::fail('يجب رفض حضور يقع خارج حدود السنة الدراسية للتسجيل.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('attendance_records', [
                'enrollment_id' => $enrollmentId,
                'attendance_date' => '2027-07-01',
            ]);
        }

        try {
            AttendanceRecord::create([
                'enrollment_id' => $enrollmentId,
                'attendance_date' => '2026-10-04',
                'status' => 'present',
                'check_in' => '10:00:00',
                'check_out' => '09:00:00',
            ]);
            self::fail('يجب رفض وقت انصراف يسبق وقت الحضور.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('attendance_records', [
                'enrollment_id' => $enrollmentId,
                'attendance_date' => '2026-10-04',
            ]);
        }

        $recoveredAssessment = app(StudentRiskAssessmentService::class)->assess(
            app(\App\Models\Enrollment::class)->findOrFail($enrollmentId),
            $now
        );

        self::assertNotSame('insufficient_data', $recoveredAssessment->risk_level);
        self::assertDatabaseHas('student_alerts', [
            'id' => $alertId,
            'status' => 'resolved',
        ]);
        self::assertDatabaseHas('student_alert_events', [
            'alert_id' => $alertId,
            'event_type' => 'status_changed',
            'from_status' => 'new',
            'to_status' => 'resolved',
        ]);

        // A low-risk reassessment may improve an existing risk alert, but must not close it automatically.
        $riskAlertId = DB::table('student_alerts')->insertGetId([
            'student_id' => $studentId,
            'enrollment_id' => $enrollmentId,
            'category' => 'general_risk',
            'severity' => 'warning',
            'title' => 'Academic risk follow-up',
            'message' => 'A staff member must review this case.',
            'status' => 'in_progress',
            'detected_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $lowRiskAssessment = app(StudentRiskAssessmentService::class)->assess(
            app(\App\Models\Enrollment::class)->findOrFail($enrollmentId),
            $now
        );

        self::assertSame('low', $lowRiskAssessment->risk_level);
        self::assertDatabaseHas('student_alerts', [
            'id' => $riskAlertId,
            'status' => 'in_progress',
            'severity' => 'info',
        ]);

        try {
            DB::table('attendance_records')->insert([
                'enrollment_id' => $enrollmentId,
                'attendance_date' => '2026-10-01',
                'status' => 'absent',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            self::fail('يجب منع تكرار الحضور للطالب في اليوم نفسه.');
        } catch (QueryException) {
            self::assertTrue(true);
        }

        $otherBranchId = DB::table('branches')->insertGetId([
            'institution_id' => $institutionId,
            'name' => 'Other Branch',
            'code' => 'OTHER',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        try {
            DB::table('enrollments')->insert([
                'student_id' => $studentId,
                'branch_id' => $otherBranchId,
                'section_id' => $sectionId,
                'academic_year_id' => $academicYearId,
                'enrollment_date' => '2026-09-02',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            self::fail('يجب منع تسجيل الطالب في فرع آخر.');
        } catch (QueryException) {
            self::assertTrue(true);
        }


        $foreignBranchSectionId = DB::table('sections')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $otherBranchId,
            'class_id' => $classId,
            'academic_year_id' => $academicYearId,
            'name' => 'Other Branch Section',
            'capacity' => 30,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        try {
            DB::table('enrollment_transfers')->insert([
                'enrollment_id' => $enrollmentId,
                'branch_id' => $branchId,
                'academic_year_id' => $academicYearId,
                'from_section_id' => $sectionId,
                'to_section_id' => $foreignBranchSectionId,
                'transfer_date' => '2026-10-02',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            self::fail('يجب منع انتقال الطالب إلى شعبة في فرع آخر.');
        } catch (QueryException) {
            self::assertTrue(true);
        }


        $routeId = DB::table('transport_routes')->insertGetId([
            'institution_id' => $institutionId, 'branch_id' => $branchId,
            'name' => 'Main Route', 'code' => 'R-01', 'direction' => 'round_trip',
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $vehicleId = DB::table('transport_vehicles')->insertGetId([
            'institution_id' => $institutionId, 'branch_id' => $branchId,
            'plate_number' => 'BUS-01', 'capacity' => 25, 'status' => 'active',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $stopId = DB::table('transport_route_stops')->insertGetId([
            'route_id' => $routeId, 'branch_id' => $branchId,
            'name' => 'Main Stop', 'sequence' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('student_transport_assignments')->insert([
            'enrollment_id' => $enrollmentId, 'branch_id' => $branchId,
            'academic_year_id' => $academicYearId, 'route_id' => $routeId,
            'vehicle_id' => $vehicleId, 'stop_id' => $stopId,
            'start_date' => '2026-09-01', 'status' => 'active',
            'created_at' => $now, 'updated_at' => $now,
        ]);

        try {
            DB::table('student_transport_assignments')->insert([
                'enrollment_id' => $enrollmentId, 'branch_id' => $branchId,
                'academic_year_id' => $academicYearId, 'route_id' => $routeId,
                'start_date' => '2026-09-02', 'status' => 'active',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            self::fail('يجب منع وجود تكليفَي نقل نشطين للتسجيل نفسه.');
        } catch (QueryException) {
            self::assertTrue(true);
        }

        // Historical inactive assignments remain allowed after the active one is replaced.
        DB::table('student_transport_assignments')
            ->where('enrollment_id', $enrollmentId)
            ->where('status', 'active')
            ->update(['status' => 'inactive', 'updated_at' => $now]);

        DB::table('student_transport_assignments')->insert([
            'enrollment_id' => $enrollmentId, 'branch_id' => $branchId,
            'academic_year_id' => $academicYearId, 'route_id' => $routeId,
            'start_date' => '2026-09-02', 'status' => 'active',
            'created_at' => $now, 'updated_at' => $now,
        ]);

        $otherRouteId = DB::table('transport_routes')->insertGetId([
            'institution_id' => $institutionId, 'branch_id' => $otherBranchId,
            'name' => 'Other Branch Route', 'code' => 'R-02', 'direction' => 'round_trip',
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        try {
            DB::table('student_transport_assignments')->insert([
                'enrollment_id' => $enrollmentId, 'branch_id' => $branchId,
                'academic_year_id' => $academicYearId, 'route_id' => $otherRouteId,
                'start_date' => '2026-09-01', 'status' => 'active',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            self::fail('يجب منع ربط تسجيل الطالب بمسار نقل من فرع آخر.');
        } catch (QueryException) {
            self::assertTrue(true);
        }

        $bookId = DB::table('library_books')->insertGetId([
            'institution_id' => $institutionId, 'isbn' => 'ISBN-TEST-1',
            'title' => 'Test Book', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $copyId = DB::table('library_book_copies')->insertGetId([
            'institution_id' => $institutionId, 'branch_id' => $branchId,
            'book_id' => $bookId, 'barcode' => 'BC-001', 'status' => 'available',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('library_loans')->insert([
            'enrollment_id' => $enrollmentId, 'branch_id' => $branchId,
            'academic_year_id' => $academicYearId, 'copy_id' => $copyId,
            'loan_date' => '2026-10-01', 'due_date' => '2026-10-15',
            'status' => 'borrowed', 'created_at' => $now, 'updated_at' => $now,
        ]);

        try {
            DB::table('library_loans')->insert([
                'enrollment_id' => $enrollmentId, 'branch_id' => $branchId,
                'academic_year_id' => $academicYearId, 'copy_id' => $copyId,
                'loan_date' => '2026-10-02', 'due_date' => '2026-10-16',
                'status' => 'borrowed', 'created_at' => $now, 'updated_at' => $now,
            ]);
            self::fail('يجب منع إعارة نسخة الكتاب نفسها مرتين في الوقت نفسه.');
        } catch (QueryException) {
            self::assertTrue(true);
        }

        $foreignCopyId = DB::table('library_book_copies')->insertGetId([
            'institution_id' => $institutionId, 'branch_id' => $otherBranchId,
            'book_id' => $bookId, 'barcode' => 'BC-OTHER', 'status' => 'available',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        try {
            DB::table('library_loans')->insert([
                'enrollment_id' => $enrollmentId, 'branch_id' => $branchId,
                'academic_year_id' => $academicYearId, 'copy_id' => $foreignCopyId,
                'loan_date' => '2026-10-02', 'due_date' => '2026-10-16',
                'status' => 'borrowed', 'created_at' => $now, 'updated_at' => $now,
            ]);
            self::fail('يجب منع إعارة نسخة كتاب من فرع آخر لتسجيل الطالب.');
        } catch (QueryException) {
            self::assertTrue(true);
        }

        $nextYearId = DB::table('academic_years')->insertGetId([
            'institution_id' => $institutionId,
            'name' => '2027-2028',
            'start_date' => '2027-09-01',
            'end_date' => '2028-06-30',
            'is_current' => false,
            'status' => 'planned',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        try {
            DB::table('enrollments')->insert([
                'student_id' => $studentId,
                'branch_id' => $branchId,
                'section_id' => $sectionId,
                'academic_year_id' => $nextYearId,
                'enrollment_date' => '2027-09-01',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            self::fail('يجب منع ربط التسجيل بشعبة من سنة دراسية أخرى.');
        } catch (QueryException) {
            self::assertTrue(true);
        }
        $subjectId = DB::table('subjects')->insertGetId([
            'institution_id' => $institutionId, 'name' => 'Mathematics',
            'code' => 'MATH-'.uniqid(), 'type' => 'compulsory', 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $termId = DB::table('terms')->insertGetId([
            'academic_year_id' => $academicYearId, 'name' => 'First Term', 'term_number' => 1,
            'start_date' => '2026-09-01', 'end_date' => '2026-12-31',
            'is_current' => true, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);

        try {
            $yearWithDependentTerm = AcademicYear::query()->findOrFail($academicYearId);
            $yearWithDependentTerm->end_date = '2026-10-15';
            $yearWithDependentTerm->save();
            self::fail('يجب منع تقليص السنة الدراسية بما يخرج فصلًا دراسيًا موجودًا عن حدودها.');
        } catch (ValidationException) {
            self::assertSame('2027-06-30', AcademicYear::query()->findOrFail($academicYearId)->end_date->format('Y-m-d'));
        }
        try {
            Term::create([
                'academic_year_id' => $academicYearId,
                'name' => 'Out of range term',
                'term_number' => 2,
                'start_date' => '2026-08-31',
                'end_date' => '2026-12-31',
                'is_current' => false,
                'status' => 'planned',
            ]);
            self::fail('يجب رفض فصل دراسي يبدأ قبل بداية السنة الدراسية.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('terms', ['name' => 'Out of range term']);
        }

        $exam = Exam::create([
            'institution_id' => $institutionId, 'section_id' => $sectionId,
            'subject_id' => $subjectId, 'academic_year_id' => $academicYearId,
            'term_id' => $termId, 'name' => 'First Test', 'exam_type' => 'monthly',
            'exam_date' => '2026-10-01', 'total_marks' => 100, 'passing_marks' => 50,
            'status' => 'completed',
        ]);

        try {
            $shortenedTerm = Term::query()->findOrFail($termId);
            $shortenedTerm->end_date = '2026-09-30';
            $shortenedTerm->save();
            self::fail('يجب منع تقليص الفصل الدراسي بما يخرج اختبارًا مسجلًا عن حدوده.');
        } catch (ValidationException) {
            self::assertSame('2026-12-31', Term::query()->findOrFail($termId)->end_date->format('Y-m-d'));
        }
        try {
            Exam::create([
                'institution_id' => $institutionId,
                'section_id' => $sectionId,
                'subject_id' => $subjectId,
                'academic_year_id' => $academicYearId,
                'term_id' => $termId,
                'name' => 'Outside academic period',
                'exam_type' => 'monthly',
                'exam_date' => '2027-07-01',
                'total_marks' => 100,
                'passing_marks' => 50,
            ]);
            self::fail('يجب رفض اختبار يقع خارج حدود السنة والفصل الدراسي.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('exams', ['name' => 'Outside academic period']);
        }

        try {
            Exam::create([
                'institution_id' => $institutionId, 'section_id' => $sectionId,
                'subject_id' => $subjectId, 'academic_year_id' => $academicYearId,
                'term_id' => $termId, 'name' => 'Invalid Test', 'exam_type' => 'monthly',
                'exam_date' => '2026-10-02', 'total_marks' => 0, 'passing_marks' => 0,
            ]);
            self::fail('يجب رفض اختبار بدرجة نهائية صفر.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }

        try {
            Exam::create([
                'institution_id' => $institutionId, 'section_id' => $sectionId,
                'subject_id' => $subjectId, 'academic_year_id' => $academicYearId,
                'term_id' => $termId, 'name' => 'Invalid Passing Mark', 'exam_type' => 'monthly',
                'exam_date' => '2026-10-02', 'total_marks' => 100, 'passing_marks' => 101,
            ]);
            self::fail('يجب رفض درجة نجاح أعلى من الدرجة النهائية.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }

        try {
            Grade::create(['exam_id' => $exam->id, 'enrollment_id' => $enrollmentId, 'marks_obtained' => 101]);
            self::fail('يجب رفض الدرجة التي تتجاوز الدرجة النهائية للاختبار.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }
        try {
            Grade::create([
                'exam_id' => $exam->id,
                'enrollment_id' => $enrollmentId,
                'marks_obtained' => 101,
                'status' => 'absent',
            ]);
            self::fail('يجب رفض درجة خارج النطاق حتى عندما تكون حالة الطالب غائباً.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }
        $grade = Grade::create([
            'exam_id' => $exam->id, 'enrollment_id' => $enrollmentId, 'marks_obtained' => 75,
        ]);
        self::assertSame($sectionId, (int) $grade->section_id);
        self::assertSame($academicYearId, (int) $grade->academic_year_id);

        try {
            $grade->delete();
            self::fail('يجب منع حذف درجة محفوظة.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('grades', ['id' => $grade->id]);
        }

        try {
            DB::table('grades')->where('id', $grade->id)->delete();
            self::fail('يجب أن تمنع قاعدة البيانات حذف الدرجة مباشرة.');
        } catch (QueryException) {
            $this->assertDatabaseHas('grades', ['id' => $grade->id]);
        }

        $exam->exam_date = '2026-10-24';
        try {
            $exam->save();
            self::fail('يجب منع تغيير تاريخ اختبار بعد تسجيل درجات مرتبطة به.');
        } catch (ValidationException) {
            self::assertSame('2026-10-01', $exam->fresh()->exam_date->format('Y-m-d'));
        }

        $exam->exam_date = '2026-10-01';
        $exam->total_marks = 70;
        try {
            $exam->save();
            self::fail('يجب منع خفض الدرجة النهائية إلى أقل من درجة مسجلة.');
        } catch (ValidationException) {
            self::assertSame('100.00', $exam->fresh()->total_marks);
        }

        try {
            DB::table('exams')->where('id', $exam->id)->update(['exam_date' => '2026-10-24']);
            self::fail('يجب أن تمنع قاعدة البيانات تغيير تاريخ الاختبار مباشرة بعد تسجيل الدرجات.');
        } catch (QueryException) {
            self::assertSame('2026-10-01', substr((string) DB::table('exams')->where('id', $exam->id)->value('exam_date'), 0, 10));
        }

        $grade->marks_obtained = 101;
        try {
            $grade->save();
            self::fail('يجب رفض تحديث درجة تتجاوز الدرجة النهائية للاختبار.');
        } catch (ValidationException) {
            self::assertSame('75.00', $grade->fresh()->marks_obtained);
        }

        $grade->marks_obtained = 80;
        $grade->save();
        self::assertSame('80.00', $grade->fresh()->marks_obtained);

        $teacherId = DB::table('staff')->insertGetId([
            'institution_id' => $institutionId, 'branch_id' => $branchId,
            'job_title' => 'Teacher', 'employment_status' => 'active',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $assignmentId = DB::table('teaching_assignments')->insertGetId([
            'institution_id' => $institutionId, 'branch_id' => $branchId,
            'teacher_id' => $teacherId, 'subject_id' => $subjectId,
            'section_id' => $sectionId, 'academic_year_id' => $academicYearId,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('timetable_entries')->insert([
            'teaching_assignment_id' => $assignmentId, 'section_id' => $sectionId,
            'day_of_week' => 1, 'starts_at' => '08:00:00', 'ends_at' => '08:45:00',
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        try {
            DB::table('timetable_entries')->insert([
                'teaching_assignment_id' => $assignmentId, 'section_id' => $nextSectionId,
                'day_of_week' => 1, 'starts_at' => '09:00:00', 'ends_at' => '09:45:00',
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
            self::fail('يجب منع ربط جدول الحصة بتكليف تدريس لشعبة مختلفة.');
        } catch (QueryException) {
            self::assertTrue(true);
        }

        // Historical/inactive timetable rows may reuse a weekly slot without conflicting.
        DB::table('timetable_entries')->insert([
            'teaching_assignment_id' => $assignmentId,
            'section_id' => $sectionId,
            'day_of_week' => 1,
            'starts_at' => '08:00:00',
            'ends_at' => '08:45:00',
            'effective_from' => '2026-10-01',
            'effective_until' => '2026-10-15',
            'is_active' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->assertDatabaseCount('timetable_entries', 2);

        TimetableEntry::create([
            'teaching_assignment_id' => $assignmentId,
            'section_id' => $sectionId,
            'day_of_week' => 2,
            'starts_at' => '10:00:00',
            'ends_at' => '10:45:00',
            'is_active' => true,
        ]);
        DB::table('staff')->where('id', $teacherId)->update(['employment_status' => 'inactive']);
        try {
            TimetableEntry::create([
                'teaching_assignment_id' => $assignmentId,
                'section_id' => $sectionId,
                'day_of_week' => 3,
                'starts_at' => '10:00:00',
                'ends_at' => '10:45:00',
                'is_active' => true,
            ]);
            self::fail('يجب منع إنشاء جدول نشط لمعلم غير نشط.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('timetable_entries', 3);
        }

        // Verify attendance ratios and the comparison of recent grades with earlier results.
        DB::table('attendance_records')->insert([
            [
                'enrollment_id' => $enrollmentId,
                'attendance_date' => '2026-10-02',
                'status' => 'absent',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'enrollment_id' => $enrollmentId,
                'attendance_date' => '2026-10-03',
                'status' => 'late',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        foreach ([
            ['2026-10-05', 90],
            ['2026-10-10', 80],
            ['2026-10-15', 70],
            ['2026-10-20', 60],
        ] as [$examDate, $marks]) {
            $trendExam = Exam::create([
                'institution_id' => $institutionId,
                'section_id' => $nextSectionId,
                'subject_id' => $subjectId,
                'academic_year_id' => $academicYearId,
                'term_id' => $termId,
                'name' => 'Trend Test '.$examDate,
                'exam_type' => 'monthly',
                'exam_date' => $examDate,
                'total_marks' => 100,
                'passing_marks' => 50,
                'status' => 'completed',
            ]);

            Grade::create([
                'exam_id' => $trendExam->id,
                'enrollment_id' => $enrollmentId,
                'marks_obtained' => $marks,
                'status' => 'graded',
            ]);
        }

        // Grades from cancelled exams must not affect risk indicators.
        $cancelledExam = Exam::create([
            'institution_id' => $institutionId,
            'section_id' => $nextSectionId,
            'subject_id' => $subjectId,
            'academic_year_id' => $academicYearId,
            'term_id' => $termId,
            'name' => 'Cancelled Test',
            'exam_type' => 'monthly',
            'exam_date' => '2026-10-18',
            'total_marks' => 100,
            'passing_marks' => 50,
            'status' => 'cancelled',
        ]);
        Grade::create([
            'exam_id' => $cancelledExam->id,
            'enrollment_id' => $enrollmentId,
            'marks_obtained' => 0,
            'status' => 'graded',
        ]);

        $calculatedAssessment = app(StudentRiskAssessmentService::class)->assess(
            app(\App\Models\Enrollment::class)->findOrFail($enrollmentId),
            $now
        );
        $indicators = collect($calculatedAssessment->indicators)->keyBy('key');

        self::assertSame(33.3, $indicators['absence_rate']['value']);
        self::assertSame(33.3, $indicators['late_rate']['value']);
        self::assertEquals(76.0, $indicators['average_grade']['value']);
        self::assertEquals(-15.0, $indicators['grade_trend']['value']);
        self::assertSame(8, $indicators['grade_trend']['points']);

        // The enrollment already reflects the documented transfer from section A to B.

        $postTransferExam = Exam::create([
            'institution_id' => $institutionId,
            'section_id' => $nextSectionId,
            'subject_id' => $subjectId,
            'academic_year_id' => $academicYearId,
            'term_id' => $termId,
            'name' => 'Post-transfer Test',
            'exam_type' => 'monthly',
            'exam_date' => '2026-10-25',
            'total_marks' => 100,
            'passing_marks' => 50,
            'status' => 'completed',
        ]);

        $postTransferGrade = Grade::create([
            'exam_id' => $postTransferExam->id,
            'enrollment_id' => $enrollmentId,
            'marks_obtained' => 65,
            'status' => 'graded',
        ]);

        self::assertSame($nextSectionId, (int) $postTransferGrade->section_id);
        // A grade may still be entered for a documented previous section after the transfer.
        $historicalExam = Exam::create([
            'institution_id' => $institutionId,
            'section_id' => $sectionId,
            'subject_id' => $subjectId,
            'academic_year_id' => $academicYearId,
            'term_id' => $termId,
            'name' => 'Historical-section Test',
            'exam_type' => 'monthly',
            'exam_date' => '2026-10-02',
            'total_marks' => 100,
            'passing_marks' => 50,
            'status' => 'completed',
        ]);
        Grade::create([
            'exam_id' => $historicalExam->id,
            'enrollment_id' => $enrollmentId,
            'marks_obtained' => 72,
            'status' => 'graded',
        ]);
        app(AcademicIntegrityService::class)->validateGrade([
            'exam_id' => $historicalExam->id,
            'enrollment_id' => $enrollmentId,
            'marks_obtained' => 72,
        ]);

        // A previous section must not accept a grade dated after the student left it.
        $lateHistoricalExam = Exam::create([
            'institution_id' => $institutionId,
            'section_id' => $sectionId,
            'subject_id' => $subjectId,
            'academic_year_id' => $academicYearId,
            'term_id' => $termId,
            'name' => 'Late Historical-section Test',
            'exam_type' => 'monthly',
            'exam_date' => '2026-10-24',
            'total_marks' => 100,
            'passing_marks' => 50,
            'status' => 'completed',
        ]);
        try {
            Grade::create([
                'exam_id' => $lateHistoricalExam->id,
                'enrollment_id' => $enrollmentId,
                'marks_obtained' => 70,
                'status' => 'graded',
            ]);
            self::fail('يجب رفض درجة اختبار قديم بتاريخ بعد انتقال الطالب إلى شعبة أخرى.');
        } catch (ValidationException) {
            self::assertDatabaseMissing('grades', [
                'exam_id' => $lateHistoricalExam->id,
                'enrollment_id' => $enrollmentId,
            ]);
        }
        try {
            app(AcademicIntegrityService::class)->validateGrade([
                'exam_id' => $lateHistoricalExam->id,
                'enrollment_id' => $enrollmentId,
                'marks_obtained' => 70,
            ]);
            self::fail('يجب أن يرفض مدقق النزاهة الأكاديمية تاريخ اختبار خارج فترة الشعبة.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }

        // A same-branch section with no enrollment or transfer history must be rejected.
        $unrelatedSectionId = DB::table('sections')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'class_id' => $classId,
            'academic_year_id' => $academicYearId,
            'name' => 'C',
            'capacity' => 30,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $unrelatedExam = Exam::create([
            'institution_id' => $institutionId,
            'section_id' => $unrelatedSectionId,
            'subject_id' => $subjectId,
            'academic_year_id' => $academicYearId,
            'term_id' => $termId,
            'name' => 'Unrelated-section Test',
            'exam_type' => 'monthly',
            'exam_date' => '2026-10-27',
            'total_marks' => 100,
            'passing_marks' => 50,
            'status' => 'completed',
        ]);
        try {
            app(AcademicIntegrityService::class)->validateGrade([
                'exam_id' => $unrelatedExam->id,
                'enrollment_id' => $enrollmentId,
                'marks_obtained' => 70,
            ]);
            self::fail('يجب أن يرفض المدقق شعبة غير مرتبطة بتاريخ تسجيل الطالب.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }
        try {
            Grade::create([
                'exam_id' => $unrelatedExam->id,
                'enrollment_id' => $enrollmentId,
                'marks_obtained' => 70,
                'status' => 'graded',
            ]);
            self::fail('يجب منع تسجيل درجة في شعبة لم يدرس فيها الطالب ولم تظهر في سجل نقله.');
        } catch (ValidationException) {
            self::assertDatabaseMissing('grades', [
                'exam_id' => $unrelatedExam->id,
                'enrollment_id' => $enrollmentId,
            ]);
        }

        self::assertDatabaseHas('grades', [
            'exam_id' => $postTransferExam->id,
            'enrollment_id' => $enrollmentId,
            'section_id' => $nextSectionId,
            'academic_year_id' => $academicYearId,
        ]);
        self::assertDatabaseHas('grades', [
            'exam_id' => $exam->id,
            'enrollment_id' => $enrollmentId,
            'section_id' => $sectionId,
        ]);

        $returnTransfer = EnrollmentTransfer::create([
            'enrollment_id' => $enrollmentId,
            'from_section_id' => $nextSectionId,
            'to_section_id' => $sectionId,
            'transfer_date' => '2026-10-26',
        ]);

        self::assertSame($branchId, (int) $returnTransfer->branch_id);
        self::assertSame($academicYearId, (int) $returnTransfer->academic_year_id);

        DB::table('enrollments')
            ->where('id', $enrollmentId)
            ->update(['section_id' => $sectionId, 'updated_at' => $now]);

        DB::table('student_behavior_records')->insert([
            'student_id' => $studentId,
            'enrollment_id' => $enrollmentId,
            'category' => 'conduct_concern',
            'severity' => 'moderate',
            'title' => 'Future behavior record',
            'observed_at' => '2027-07-01 09:00:00',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        try {
            $shortenedYear = AcademicYear::query()->findOrFail($academicYearId);
            $shortenedYear->end_date = '2027-06-29';
            $shortenedYear->save();
            self::fail('يجب منع تقليص السنة الدراسية بما يخرج سجل سلوك مرتبطًا بتسجيل موجود خارجها.');
        } catch (ValidationException) {
            self::assertSame('2027-06-30', AcademicYear::query()->findOrFail($academicYearId)->end_date->format('Y-m-d'));
        }
    }
}
