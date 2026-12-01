<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentRiskAssessmentDatabaseIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_rejects_risk_score_above_one_hundred_on_insert(): void
    {
        $scope = $this->schoolScope();

        $this->expectException(QueryException::class);

        $this->createAssessment($scope, ['risk_score' => 101]);
    }

    public function test_database_rejects_confidence_score_outside_zero_to_one_hundred_on_insert(): void
    {
        $scope = $this->schoolScope();

        $this->expectException(QueryException::class);

        $this->createAssessment($scope, ['confidence_score' => 100.01]);
    }

    public function test_database_rejects_negative_confidence_score_on_insert(): void
    {
        $scope = $this->schoolScope();

        $this->expectException(QueryException::class);

        $this->createAssessment($scope, ['confidence_score' => -0.01]);
    }

    public function test_database_rejects_reversed_assessment_period_on_insert(): void
    {
        $scope = $this->schoolScope();

        $this->expectException(QueryException::class);

        $this->createAssessment($scope, [
            'period_start' => '2026-12-10',
            'period_end' => '2026-12-01',
        ]);
    }

    public function test_database_rejects_out_of_range_risk_score_on_update(): void
    {
        $scope = $this->schoolScope();
        $assessmentId = $this->createAssessment($scope);

        $this->expectException(QueryException::class);

        DB::table('student_risk_assessments')
            ->where('id', $assessmentId)
            ->update(['risk_score' => 101]);
    }

    public function test_database_rejects_confidence_score_above_one_hundred_on_update(): void
    {
        $scope = $this->schoolScope();
        $assessmentId = $this->createAssessment($scope);

        $this->expectException(QueryException::class);

        DB::table('student_risk_assessments')
            ->where('id', $assessmentId)
            ->update(['confidence_score' => 100.01]);
    }

    public function test_database_rejects_reversed_assessment_period_on_update(): void
    {
        $scope = $this->schoolScope();
        $assessmentId = $this->createAssessment($scope);

        $this->expectException(QueryException::class);

        DB::table('student_risk_assessments')
            ->where('id', $assessmentId)
            ->update([
                'period_start' => '2026-12-10',
                'period_end' => '2026-12-01',
            ]);
    }

    public function test_database_accepts_boundary_values_and_nullable_assessment_period(): void
    {
        $scope = $this->schoolScope();

        $assessmentId = $this->createAssessment($scope, [
            'risk_score' => 100,
            'confidence_score' => 100,
            'period_start' => null,
            'period_end' => null,
        ]);

        $this->assertDatabaseHas('student_risk_assessments', [
            'id' => $assessmentId,
            'risk_score' => 100,
            'confidence_score' => 100,
            'period_start' => null,
            'period_end' => null,
        ]);

        $minimumId = $this->createAssessment($scope, [
            'risk_score' => 0,
            'confidence_score' => 0,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-01',
        ]);

        $this->assertDatabaseHas('student_risk_assessments', [
            'id' => $minimumId,
            'risk_score' => 0,
            'confidence_score' => 0,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-01',
        ]);
    }

    private function schoolScope(): array
    {
        $now = now();
        $timestamp = $now->toDateTimeString();

        $institutionId = DB::table('institutions')->insertGetId([
            'name' => 'Risk Bounds School',
            'code' => 'RISK-'.str()->random(10),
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

        $academicYearId = DB::table('academic_years')->insertGetId([
            'institution_id' => $institutionId,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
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
            'academic_year_id' => $academicYearId,
            'name' => 'A',
            'capacity' => 30,
            'is_active' => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $studentId = DB::table('students')->insertGetId([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'student_no' => 'ST-'.str()->random(10),
            'full_name' => 'Risk Bounds Student',
            'gender' => 'male',
            'status' => 'active',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $enrollmentId = DB::table('enrollments')->insertGetId([
            'student_id' => $studentId,
            'branch_id' => $branchId,
            'section_id' => $sectionId,
            'academic_year_id' => $academicYearId,
            'enrollment_date' => '2026-09-01',
            'status' => 'active',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        return [
            'student_id' => $studentId,
            'enrollment_id' => $enrollmentId,
        ];
    }

    private function createAssessment(array $scope, array $overrides = []): int
    {
        $timestamp = now()->toDateTimeString();

        return DB::table('student_risk_assessments')->insertGetId(array_merge([
            'student_id' => $scope['student_id'],
            'enrollment_id' => $scope['enrollment_id'],
            'risk_level' => 'low',
            'risk_score' => 50,
            'confidence_score' => 50,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'assessed_at' => $timestamp,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ], $overrides));
    }
}
