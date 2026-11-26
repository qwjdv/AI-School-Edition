<?php

namespace App\Console\Commands;

use App\Models\Enrollment;
use App\Services\StudentRiskAssessmentService;
use Carbon\Carbon;
use DateTimeImmutable;
use InvalidArgumentException;
use Illuminate\Console\Command;
use Throwable;

class AssessAllStudentRisks extends Command
{
    protected $signature = 'students:assess-risks {--date= : Assessment date in YYYY-MM-DD format}';

    protected $description = 'Assess all enrollments in the current academic year and generate risk alerts';

    public function handle(StudentRiskAssessmentService $assessmentService): int
    {
        try {
            $dateOption = $this->option('date');

            if ($dateOption !== null) {
                $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $dateOption);
                $dateErrors = DateTimeImmutable::getLastErrors();

                if (
                    $parsedDate === false ||
                    $parsedDate->format('Y-m-d') !== $dateOption ||
                    ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
                ) {
                    throw new InvalidArgumentException('Invalid assessment date.');
                }

                $asOf = Carbon::instance($parsedDate)->startOfDay();
            } else {
                $asOf = now()->startOfDay();
            }
        } catch (Throwable) {
            $this->error('التاريخ غير صحيح. استخدم تاريخاً صالحاً بالصيغة YYYY-MM-DD.');

            return self::INVALID;
        }

        $total = 0;
        $assessed = 0;
        $failed = 0;

        Enrollment::query()
            ->where('status', 'active')
            ->whereHas('academicYear', fn ($query) => $query
                ->where('is_current', true)
                ->where('status', 'active'))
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
