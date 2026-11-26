<?php

namespace App\Console\Commands;

use App\Models\Enrollment;
use App\Services\StudentRiskAssessmentService;
use Illuminate\Console\Command;

class AssessStudentRisk extends Command
{
    protected $signature = 'students:assess-risk {enrollment : ID of the student enrollment to assess}';

    protected $description = 'Create an explainable student risk assessment from recent attendance and grades';

    public function handle(StudentRiskAssessmentService $assessmentService): int
    {
        $enrollment = Enrollment::query()->find($this->argument('enrollment'));

        if (!$enrollment) {
            $this->error('لم يتم العثور على التسجيل الدراسي المطلوب.');

            return self::FAILURE;
        }

        $assessment = $assessmentService->assess($enrollment);

        $this->info('تم إنشاء تقييم المخاطر بنجاح.');
        $this->line('الطالب: ' . $assessment->student->full_name);
        $this->line('درجة المخاطر: ' . $assessment->risk_score . '/100');
        $this->line('المستوى: ' . $assessment->risk_level);
        $this->line('اكتمال البيانات: ' . $assessment->confidence_score . '%');
        $this->line('إصدار القواعد: ' . $assessment->model_version);

        $alert = $assessment->student->alerts()
            ->where('risk_assessment_id', $assessment->id)
            ->first();

        if ($alert) {
            $this->warn('تم إنشاء تنبيه متابعة بمستوى: ' . $alert->severity);
            $this->line('حالة التنبيه: ' . $alert->status);
        } else {
            $this->line('لم يتطلب هذا التقييم إنشاء تنبيه تلقائي.');
        }

        return self::SUCCESS;
    }
}
