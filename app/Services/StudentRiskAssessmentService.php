<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\StudentRiskAssessment;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StudentRiskAssessmentService
{
    /**
     * Explainable baseline rules. This is not a trained machine-learning model.
     */
    public const MODEL_VERSION = 'baseline-rules-1.1';

    public function assess(Enrollment $enrollment, ?CarbonInterface $asOf = null): StudentRiskAssessment
    {
        $enrollment->loadMissing('student');

        if (!$enrollment->student) {
            throw new InvalidArgumentException('لا يمكن تقييم تسجيل دراسي لا يرتبط بطالب.');
        }

        $end = Carbon::parse($asOf ?? now())->startOfDay();
        $start = $end->copy()->subDays(89);

        $attendance = $enrollment->attendanceRecords()
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->get();

        $grades = $enrollment->grades()
            ->with('exam:id,exam_date,total_marks')
            ->where('status', 'graded')
            ->whereHas('exam', function ($query) use ($start, $end) {
                $query->whereBetween('exam_date', [$start->toDateString(), $end->toDateString()])
                    ->where('total_marks', '>', 0)
                    ->where('status', 'completed');
            })
            ->get()
            ->filter(fn ($grade) => $grade->exam && (float) $grade->exam->total_marks > 0)
            ->sortBy(fn ($grade) => $grade->exam->exam_date?->format('Y-m-d') ?? '');

        $behaviorRecords = $enrollment->behaviorRecords()
            ->whereBetween('observed_at', [$start, $end->copy()->endOfDay()])
            ->where('category', 'conduct_concern')
            ->whereIn('severity', ['moderate', 'high'])
            ->get(['category', 'severity']);

        $behaviorCount = $behaviorRecords->count();
        $behaviorPoints = min(20, ($behaviorRecords->where('severity', 'moderate')->count() * 4)
            + ($behaviorRecords->where('severity', 'high')->count() * 8));

        $indicators = [];
        $score = $behaviorPoints;

        if ($behaviorCount > 0) {
            $indicators[] = [
                'key' => 'behavior_concerns',
                'label' => 'ملاحظات سلوكية تحتاج متابعة',
                'value' => $behaviorCount,
                'unit' => 'records',
                'points' => $behaviorPoints,
                'evidence_count' => $behaviorCount,
            ];
        }

        // Excused absences are excluded from the denominator because they are not unexcused attendance failures.
        $attendance = $attendance->whereIn('status', ['present', 'absent', 'late'])->values();
        $attendanceCount = $attendance->count();
        $absenceRate = $attendanceCount > 0
            ? ($attendance->where('status', 'absent')->count() / $attendanceCount) * 100
            : null;
        $lateRate = $attendanceCount > 0
            ? ($attendance->where('status', 'late')->count() / $attendanceCount) * 100
            : null;

        if ($absenceRate !== null) {
            $absencePoints = min(40, (int) round($absenceRate * 0.8));
            $score += $absencePoints;
            $indicators[] = [
                'key' => 'absence_rate',
                'label' => 'نسبة الغياب',
                'value' => round($absenceRate, 1),
                'unit' => 'percent',
                'points' => $absencePoints,
                'evidence_count' => $attendanceCount,
            ];
        }

        if ($lateRate !== null) {
            $latePoints = min(15, (int) round($lateRate * 0.5));
            $score += $latePoints;
            $indicators[] = [
                'key' => 'late_rate',
                'label' => 'نسبة التأخر',
                'value' => round($lateRate, 1),
                'unit' => 'percent',
                'points' => $latePoints,
                'evidence_count' => $attendanceCount,
            ];
        }

        $percentages = $grades->map(function ($grade) {
            $marks = (float) $grade->marks_obtained;
            $totalMarks = (float) $grade->exam->total_marks;

            if ($marks < 0 || $marks > $totalMarks) {
                throw new InvalidArgumentException(
                    'توجد درجة غير صالحة في بيانات الطالب؛ يجب أن تكون بين صفر والدرجة النهائية للاختبار.'
                );
            }

            return ($marks / $totalMarks) * 100;
        })->values();

        $averageGrade = $percentages->isNotEmpty() ? $percentages->avg() : null;
        if ($averageGrade !== null) {
            $gradePoints = match (true) {
                $averageGrade < 40 => 35,
                $averageGrade < 50 => 30,
                $averageGrade < 60 => 22,
                $averageGrade < 70 => 12,
                default => 0,
            };
            $score += $gradePoints;
            $indicators[] = [
                'key' => 'average_grade',
                'label' => 'متوسط الدرجات',
                'value' => round($averageGrade, 1),
                'unit' => 'percent',
                'points' => $gradePoints,
                'evidence_count' => $percentages->count(),
            ];
        }

        $trend = $this->calculateGradeTrend($percentages);
        if ($trend !== null) {
            $decline = max(0, -$trend);
            $trendPoints = min(15, (int) round($decline * 0.5));
            $score += $trendPoints;
            $indicators[] = [
                'key' => 'grade_trend',
                'label' => 'اتجاه الأداء الدراسي',
                'value' => round($trend, 1),
                'unit' => 'percentage_points',
                'points' => $trendPoints,
                'evidence_count' => $percentages->count(),
            ];
        }

        $score = min(100, max(0, $score));
        $evidenceCount = $attendanceCount + $percentages->count() + $behaviorCount;
        $hasAcademicEvidence = $attendanceCount > 0 || $percentages->isNotEmpty();
        $riskLevel = !$hasAcademicEvidence
            ? 'insufficient_data'
            : match (true) {
                $score >= 75 => 'critical',
                $score >= 50 => 'high',
                $score >= 25 => 'moderate',
                default => 'low',
            };
        $confidence = min(95, round(($attendanceCount / 10 * 45) + ($percentages->count() / 4 * 40) + min(15, $behaviorCount * 3), 2));
        if ($evidenceCount === 0) {
            $confidence = 0;
        }

        // Keep persisted values within the documented 0–100 scale.
        if ($score < 0 || $score > 100) {
            throw new InvalidArgumentException('درجة المخاطر يجب أن تكون بين 0 و100.');
        }

        if ($confidence !== null && ($confidence < 0 || $confidence > 100)) {
            throw new InvalidArgumentException('مؤشر اكتمال البيانات يجب أن يكون بين 0 و100.');
        }

        $recommendations = $this->recommendations($absenceRate, $lateRate, $averageGrade, $trend, $behaviorCount);
        $explanation = $this->buildExplanation($score, $riskLevel, $absenceRate, $lateRate, $averageGrade, $trend, $evidenceCount, $behaviorCount);

        return DB::transaction(function () use (
            $enrollment,
            $riskLevel,
            $score,
            $confidence,
            $start,
            $end,
            $indicators,
            $explanation,
            $recommendations
        ) {
            $assessment = StudentRiskAssessment::create([
                'student_id' => $enrollment->student_id,
                'enrollment_id' => $enrollment->id,
                'risk_level' => $riskLevel,
                'risk_score' => $score,
                'confidence_score' => $confidence,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'indicators' => $indicators,
                'explanation' => $explanation,
                'recommended_actions' => $recommendations,
                'model_version' => self::MODEL_VERSION,
                'assessed_at' => $end->copy()->endOfDay(),
            ]);

            app(StudentAlertAutomationService::class)->createFromAssessment($assessment);

            return $assessment;
        });
    }

    private function calculateGradeTrend(Collection $percentages): ?float
    {
        if ($percentages->count() < 4) {
            return null;
        }

        $previous = $percentages->slice(0, -3);
        $recent = $percentages->slice(-3);

        return (float) $recent->avg() - (float) $previous->avg();
    }

    private function recommendations(?float $absenceRate, ?float $lateRate, ?float $averageGrade, ?float $trend, int $behaviorCount): array
    {
        $actions = [];

        if ($absenceRate === null && $averageGrade === null) {
            $actions[] = 'البيانات الحالية غير كافية لتقدير مستوى الطالب؛ يجب استكمال سجلات الحضور والدرجات قبل الاعتماد على التقييم.';
        }

        if ($absenceRate !== null && $absenceRate >= 15) {
            $actions[] = 'التواصل مع ولي الأمر للتحقق من أسباب الغياب ووضع خطة للانتظام.';
        }

        if ($lateRate !== null && $lateRate >= 20) {
            $actions[] = 'متابعة أسباب التأخر الصباحي والاتفاق على خطة حضور واضحة.';
        }

        if ($averageGrade !== null && $averageGrade < 60) {
            $actions[] = 'إعداد خطة دعم أكاديمي في المواد التي يظهر فيها انخفاض التحصيل.';
        }

        if ($trend !== null && $trend <= -10) {
            $actions[] = 'مراجعة التراجع في نتائج الاختبارات ومتابعة الطالب أسبوعياً.';
        }

        if ($behaviorCount > 0) {
            $actions[] = 'مراجعة الملاحظات السلوكية مع الطالب وولي الأمر ووضع خطة دعم تربوية مناسبة.';
        }

        if ($actions === []) {
            $actions[] = 'الاستمرار في متابعة الحضور والدرجات وإعادة التقييم بصورة دورية.';
        }

        return $actions;
    }

    private function buildExplanation(
        int $score,
        string $riskLevel,
        ?float $absenceRate,
        ?float $lateRate,
        ?float $averageGrade,
        ?float $trend,
        int $evidenceCount,
        int $behaviorCount
    ): string {
        $parts = [
            'التقييم ناتج عن قواعد أولية قابلة للتفسير، وليس تنبؤاً صادراً عن نموذج تعلم آلي مدرّب.',
            'مؤشر اكتمال البيانات المسجل في confidence_score يعكس كمية الأدلة المتاحة فقط، ولا يمثل احتمال صحة التقييم.',
            'درجة المخاطر: ' . $score . '/100 (' . $riskLevel . ').',
        ];

        $parts[] = $absenceRate === null
            ? 'لا توجد سجلات حضور كافية خلال فترة التقييم.'
            : 'نسبة الغياب: ' . round($absenceRate, 1) . '%.';

        if ($lateRate !== null) {
            $parts[] = 'نسبة التأخر: ' . round($lateRate, 1) . '%.';
        }

        if ($averageGrade !== null) {
            $parts[] = 'متوسط الدرجات: ' . round($averageGrade, 1) . '%.';
        }

        if ($trend !== null) {
            $parts[] = 'التغير في متوسط آخر ثلاث نتائج مقارنة بالنتائج السابقة: ' . round($trend, 1) . ' نقطة مئوية.';
        }

        if ($behaviorCount > 0) {
            $parts[] = 'عدد الملاحظات السلوكية المتوسطة أو المرتفعة خلال فترة التقييم: ' . $behaviorCount . '.';
        }

        $parts[] = 'عدد السجلات المستخدمة: ' . $evidenceCount . '.';

        return implode(' ', $parts);
    }
}
