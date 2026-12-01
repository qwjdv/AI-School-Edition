<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AcademicRecordDatabaseIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_exam_model_updates_run_inside_a_parent_row_locking_transaction(): void
    {
        $scope = $this->schoolScope();
        $examId = $this->createExam($scope);
        $exam = \App\Models\Exam::query()->findOrFail($examId);
        $baselineTransactionLevel = DB::transactionLevel();
        $transactionWasActive = false;

        \App\Models\Exam::saving(function () use (&$transactionWasActive, $baselineTransactionLevel): void {
            $transactionWasActive = DB::transactionLevel() > $baselineTransactionLevel;
        });

        $exam->name = 'Updated exam';
        $exam->save();

        self::assertTrue($transactionWasActive);
    }

    public function test_grade_model_saves_run_inside_a_parent_row_locking_transaction(): void
    {
        $scope = $this->schoolScope();
        $examId = $this->createExam($scope);
        $baselineTransactionLevel = DB::transactionLevel();
        $transactionWasActive = false;

        \App\Models\Grade::saving(function () use (&$transactionWasActive, $baselineTransactionLevel): void {
            $transactionWasActive = DB::transactionLevel() > $baselineTransactionLevel;
        });

        \App\Models\Grade::create([
            'exam_id' => $examId,
            'enrollment_id' => $scope['enrollment_id'],
            'marks_obtained' => 85,
            'status' => 'graded',
        ]);

        self::assertTrue($transactionWasActive);
    }

    public function test_database_rejects_exam_with_zero_total_marks(): void
    {
        $scope = $this->schoolScope();

        $this->expectException(QueryException::class);

        $this->createExam($scope, ['total_marks' => 0]);
    }

    public function test_database_rejects_passing_marks_above_exam_total_on_insert(): void
    {
        $scope = $this->schoolScope();

        $this->expectException(QueryException::class);

        $this->createExam($scope, ['passing_marks' => 101]);
    }

    public function test_database_rejects_invalid_exam_marks_on_update(): void
    {
        $scope = $this->schoolScope();
        $examId = $this->createExam($scope);

        $this->expectException(QueryException::class);

        DB::table('exams')->where('id', $examId)->update([
            'passing_marks' => 101,
        ]);
    }

    public function test_database_rejects_reducing_exam_total_below_an_existing_grade(): void
    {
        $scope = $this->schoolScope();
        $examId = $this->createExam($scope);
        $this->createGrade($scope, $examId, ['marks_obtained' => 80]);

        $this->expectException(QueryException::class);

        DB::table('exams')->where('id', $examId)->update([
            'total_marks' => 79,
        ]);
    }

    public function test_database_rejects_grade_above_exam_total_on_insert(): void
    {
        $scope = $this->schoolScope();
        $examId = $this->createExam($scope);

        $this->expectException(QueryException::class);

        $this->createGrade($scope, $examId, ['marks_obtained' => 100.01]);
    }

    public function test_database_rejects_negative_grade_on_insert(): void
    {
        $scope = $this->schoolScope();
        $examId = $this->createExam($scope);

        $this->expectException(QueryException::class);

        $this->createGrade($scope, $examId, ['marks_obtained' => -0.01]);
    }

    public function test_database_rejects_grade_above_exam_total_on_update(): void
    {
        $scope = $this->schoolScope();
        $examId = $this->createExam($scope);
        $gradeId = $this->createGrade($scope, $examId);

        $this->expectException(QueryException::class);

        DB::table('grades')->where('id', $gradeId)->update([
            'marks_obtained' => 100.01,
        ]);
    }

    public function test_database_rejects_attendance_check_out_before_check_in_on_insert(): void
    {
        $scope = $this->schoolScope();
        $timestamp = now()->toDateTimeString();

        $this->expectException(QueryException::class);

        DB::table('attendance_records')->insert([
            'enrollment_id' => $scope['enrollment_id'],
            'attendance_date' => '2026-10-01',
            'status' => 'present',
            'check_in' => '10:00:00',
            'check_out' => '09:00:00',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    public function test_database_rejects_attendance_check_out_before_check_in_on_update(): void
    {
        $scope = $this->schoolScope();
        $timestamp = now()->toDateTimeString();

        $attendanceId = DB::table('attendance_records')->insertGetId([
            'enrollment_id' => $scope['enrollment_id'],
            'attendance_date' => '2026-10-01',
            'status' => 'present',
            'check_in' => '08:00:00',
            'check_out' => '09:00:00',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $this->expectException(QueryException::class);

        DB::table('attendance_records')->where('id', $attendanceId)->update([
            'check_out' => '07:00:00',
        ]);
    }

    public function test_database_accepts_valid_exam_grade_and_attendance_boundaries(): void
    {
        $scope = $this->schoolScope();
        $examId = $this->createExam($scope, [
            'total_marks' => 100,
            'passing_marks' => 100,
        ]);
        $gradeId = $this->createGrade($scope, $examId, [
            'marks_obtained' => 100,
        ]);
        $timestamp = now()->toDateTimeString();

        $attendanceId = DB::table('attendance_records')->insertGetId([
            'enrollment_id' => $scope['enrollment_id'],
            'attendance_date' => '2026-10-01',
            'status' => 'present',
            'check_in' => '08:00:00',
            'check_out' => '08:00:00',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $this->assertDatabaseHas('grades', ['id' => $gradeId, 'marks_obtained' => 100]);
        $this->assertDatabaseHas('attendance_records', ['id' => $attendanceId]);
    }

    private function schoolScope(): array
    {
        $timestamp = now()->toDateTimeString();

        $institutionId = DB::table('institutions')->insertGetId([
            'name' => 'Academic Bounds School',
            'code' => 'AC-'.uniqid(),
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

        $yearId = DB::table('academic_years')->insertGetId([
            'institution_id' => $institutionId,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'is_current' => true,
            'status' => 'active',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $termId = DB::table('terms')->insertGetId([
            'academic_year_id' => $yearId,
            'name' => 'First Term',
            'term_number' => 1,
            'start_date' => '2026-09-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
            'status' => 'active',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $classId = DB::table('classes')->insertGetId([
            'institution_id' => $institutionId,
            'name' => 'First Grade',
            'code' => 'G1',
            'is_active' => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $sectionId = DB::table('sections')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'class_id' => $classId,
            'academic_year_id' => $yearId,
            'name' => 'A',
            'capacity' => 30,
            'is_active' => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $subjectId = DB::table('subjects')->insertGetId([
            'institution_id' => $institutionId,
            'name' => 'Mathematics',
            'code' => 'MATH',
            'type' => 'compulsory',
            'is_active' => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $studentId = DB::table('students')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'student_no' => 'ST-'.uniqid(),
            'full_name' => 'Academic Bounds Student',
            'gender' => 'male',
            'status' => 'active',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $enrollmentId = DB::table('enrollments')->insertGetId([
            'student_id' => $studentId,
            'branch_id' => $branchId,
            'section_id' => $sectionId,
            'academic_year_id' => $yearId,
            'enrollment_date' => '2026-09-01',
            'status' => 'active',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        return [
            'institution_id' => $institutionId,
            'academic_year_id' => $yearId,
            'term_id' => $termId,
            'section_id' => $sectionId,
            'subject_id' => $subjectId,
            'enrollment_id' => $enrollmentId,
        ];
    }

    private function createExam(array $scope, array $overrides = []): int
    {
        $timestamp = now()->toDateTimeString();

        return DB::table('exams')->insertGetId(array_merge([
            'institution_id' => $scope['institution_id'],
            'section_id' => $scope['section_id'],
            'subject_id' => $scope['subject_id'],
            'academic_year_id' => $scope['academic_year_id'],
            'term_id' => $scope['term_id'],
            'name' => 'Midterm Exam',
            'exam_type' => 'midterm',
            'exam_date' => '2026-10-01',
            'total_marks' => 100,
            'passing_marks' => 50,
            'status' => 'scheduled',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ], $overrides));
    }

    private function createGrade(array $scope, int $examId, array $overrides = []): int
    {
        $timestamp = now()->toDateTimeString();

        return DB::table('grades')->insertGetId(array_merge([
            'exam_id' => $examId,
            'enrollment_id' => $scope['enrollment_id'],
            'section_id' => $scope['section_id'],
            'academic_year_id' => $scope['academic_year_id'],
            'marks_obtained' => 80,
            'status' => 'graded',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ], $overrides));
    }
}
