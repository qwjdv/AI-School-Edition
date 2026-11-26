<?php

namespace App\Console\Commands;

use App\Models\Enrollment;
use App\Services\StudentRiskAssessmentService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Throwable;

class AssessAllStudentRisks extends Command
{
    protected $signature = 'students:assess-risks {--date= : Assessment date in YYYY-MM-DD format}';

    protected $description = 'Assess all enrollments in the current academic year and generate risk alerts';

    public function handle(StudentRiskAssessmentService $assessmentService): int
    {
        try {
            $asOf = $this->option('date')
                ? Carbon::createFromFormat('Y-m-d', $this->option('date'))->startOfDay()
                : now()->startOfDay();
        } catch (Throwable) {
            $this->error('صيغة التاريخ غير صحيحة. استخدم YYYY-MM-DD.');

            return self::INVALID;
        }

        $total = 0;
        $assessed = 0;
        $failed = 0;

        Enrollment::query()
            ->whereHas('academicYear', fn ($query) => $query->where('is_current', true))
            ->with('student:id,full_name')
            ->chunkById(100, function ($enrollments) use ($assessmentService, $asOf, &$total, &$assessed, &$failed) {
                foreach ($enrollments as $enrollment) {
                    $total++;

                    try {
                        $assessmentService->assess($enrollment, $asOf);
                        $assessed++;
                    } catch (Throwable $exception) {
                        $failed++;
                        report($exception);
                        $this->warn('تعذر تقييم التسجيل رقم ' . $enrollment->id . '. راجع سجل الأخطاء.');
                    }
                }
            });

        $this->info('اكتملت دورة تقييم التعثر الدراسي.');
        $this->line('إجمالي التسجيلات: ' . $total);
        $this->line('التقييمات الناجحة: ' . $assessed);
        $this->line('التقييمات المتعثرة: ' . $failed);

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
