<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\EnrollmentTransfer;
use App\Models\Section;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class EnrollmentTransferService
{
    /**
     * Transfer an active enrollment between sections in the same class,
     * branch, and academic year. Authorization is enforced by the caller.
     */
    public function transfer(
        Enrollment $enrollment,
        int $targetSectionId,
        string $transferDate,
        int $actorUserId,
        ?string $reason = null,
        ?string $notes = null
    ): EnrollmentTransfer {
        $data = Validator::make([
            'target_section_id' => $targetSectionId,
            'transfer_date' => $transferDate,
            'reason' => $reason,
            'notes' => $notes,
        ], [
            'target_section_id' => ['required', 'integer', 'exists:sections,id'],
            'transfer_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ])->validate();

        return DB::transaction(function () use ($enrollment, $data, $actorUserId) {
            $enrollment = Enrollment::query()
                ->lockForUpdate()
                ->findOrFail($enrollment->id);

            if ($enrollment->status !== 'active') {
                throw ValidationException::withMessages([
                    'enrollment_id' => 'لا يمكن نقل تسجيل غير نشط.',
                ]);
            }

            $lockedSections = Section::query()
                ->whereIn('id', [$enrollment->section_id, $data['target_section_id']])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $currentSection = $lockedSections->get($enrollment->section_id);
            $targetSection = $lockedSections->get($data['target_section_id']);

            if (!$currentSection || !$targetSection) {
                throw ValidationException::withMessages([
                    'target_section_id' => 'تعذر العثور على الشعبة الحالية أو المستهدفة.',
                ]);
            }

            if ((int) $targetSection->id === (int) $currentSection->id) {
                throw ValidationException::withMessages([
                    'target_section_id' => 'الشعبة المحددة هي الشعبة الحالية للطالب.',
                ]);
            }

            if (!(bool) $targetSection->is_active
                || (int) $targetSection->branch_id !== (int) $enrollment->branch_id
                || (int) $targetSection->academic_year_id !== (int) $enrollment->academic_year_id
                || (int) $targetSection->class_id !== (int) $currentSection->class_id) {
                throw ValidationException::withMessages([
                    'target_section_id' => 'يجب اختيار شعبة نشطة من الصف والفرع والسنة الدراسية نفسها.',
                ]);
            }

            $effectiveDate = Carbon::parse($data['transfer_date'])->startOfDay();
            $academicYear = $enrollment->academicYear()->firstOrFail();
            if ($effectiveDate->lt($academicYear->start_date->copy()->startOfDay())
                || $effectiveDate->gt($academicYear->end_date->copy()->endOfDay())) {
                throw ValidationException::withMessages([
                    'transfer_date' => 'يجب أن يقع تاريخ النقل داخل حدود السنة الدراسية للتسجيل.',
                ]);
            }

            if ($effectiveDate->lt(Carbon::parse($enrollment->enrollment_date)->startOfDay())) {
                throw ValidationException::withMessages([
                    'transfer_date' => 'تاريخ النقل لا يمكن أن يسبق تاريخ تسجيل الطالب.',
                ]);
            }

            if ($effectiveDate->gt(now()->startOfDay())) {
                throw ValidationException::withMessages([
                    'transfer_date' => 'لا يمكن تسجيل نقل بتاريخ مستقبلي؛ يجب تنفيذ النقل عند حلول تاريخه.',
                ]);
            }

            $lastTransferDate = EnrollmentTransfer::query()
                ->where('enrollment_id', $enrollment->id)
                ->max('transfer_date');
            if ($lastTransferDate !== null && $effectiveDate->lte(Carbon::parse($lastTransferDate)->startOfDay())) {
                throw ValidationException::withMessages([
                    'transfer_date' => 'يجب أن يكون تاريخ النقل بعد تاريخ آخر انتقال مسجل للطالب.',
                ]);
            }

            $activeCount = Enrollment::query()
                ->where('section_id', $targetSection->id)
                ->where('academic_year_id', $enrollment->academic_year_id)
                ->where('status', 'active')
                ->count();

            if ($activeCount >= (int) $targetSection->capacity) {
                throw ValidationException::withMessages([
                    'target_section_id' => 'الشعبة المحددة وصلت إلى سعتها الاستيعابية.',
                ]);
            }

            $transfer = EnrollmentTransfer::create([
                'enrollment_id' => $enrollment->id,
                'from_section_id' => $currentSection->id,
                'to_section_id' => $targetSection->id,
                'transferred_by' => $actorUserId,
                'transfer_date' => $data['transfer_date'],
                'reason' => $data['reason'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $enrollment->update(['section_id' => $targetSection->id]);

            $student = $enrollment->student()->firstOrFail();
            app(AuditLogService::class)->record(
                $transfer,
                'enrollment.transferred',
                User::query()->findOrFail($actorUserId),
                ['section_id' => $currentSection->id],
                ['section_id' => $targetSection->id, 'transfer_date' => $data['transfer_date']],
                (int) $student->institution_id,
                (int) $enrollment->branch_id,
            );

            return $transfer->refresh();
        });
    }
}
