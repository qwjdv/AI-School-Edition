<?php

namespace App\Services;

use App\Models\StudentAlert;
use App\Models\StudentAlertEvent;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class StudentAlertLifecycleService
{
    /**
     * Mark an alert as read without changing its workflow status.
     * Authorization and institution/branch scoping must be enforced by the caller.
     */
    public function markRead(StudentAlert $alert, int $actorUserId): StudentAlert
    {
        return DB::transaction(function () use ($alert, $actorUserId) {
            $alert = StudentAlert::query()->lockForUpdate()->findOrFail($alert->id);

            if ($alert->read_at === null) {
                $alert->update(['read_at' => now()]);
                $this->recordEvent($alert, $actorUserId, 'read', $alert->status, $alert->status, 'تمت قراءة التنبيه.');
            }

            return $alert->refresh();
        });
    }

    public function acknowledge(StudentAlert $alert, int $actorUserId): StudentAlert
    {
        return $this->transition(
            $alert,
            $actorUserId,
            ['new', 'acknowledged'],
            'acknowledged',
            'acknowledged',
            'تم الإقرار باستلام التنبيه.',
            ['acknowledged_at' => now(), 'acknowledged_by' => $actorUserId]
        );
    }

    /**
     * Assign an open alert to a staff account.
     */
    public function assign(StudentAlert $alert, int $assignedTo, int $actorUserId): StudentAlert
    {
        $validated = Validator::make(['assigned_to' => $assignedTo], [
            'assigned_to' => ['required', 'integer', 'exists:users,id'],
        ])->validate();

        return DB::transaction(function () use ($alert, $validated, $actorUserId) {
            $alert = StudentAlert::query()
                ->with('student')
                ->lockForUpdate()
                ->findOrFail($alert->id);

            if (!in_array($alert->status, ['new', 'acknowledged', 'in_progress'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'لا يمكن إسناد تنبيه مغلق؛ أعد فتحه أولاً.',
                ]);
            }

            $student = $alert->student;

            if (!$student || !$student->institution_id || !$student->branch_id) {
                throw ValidationException::withMessages([
                    'assigned_to' => 'لا يمكن إسناد التنبيه لعدم اكتمال نطاق المؤسسة والفرع للطالب.',
                ]);
            }

            $assignee = User::query()->findOrFail($validated['assigned_to']);

            $isActiveStaffInSameBranch = Staff::query()
                ->where('user_id', $assignee->id)
                ->where('institution_id', $student->institution_id)
                ->where('branch_id', $student->branch_id)
                ->where('employment_status', 'active')
                ->exists();

            if (!$isActiveStaffInSameBranch
                || !$assignee->hasPermission(
                    'alerts.view',
                    (int) $student->institution_id,
                    (int) $student->branch_id
                )) {
                throw ValidationException::withMessages([
                    'assigned_to' => 'يجب إسناد التنبيه إلى موظف نشط لديه صلاحية متابعة التنبيهات في فرع الطالب نفسه.',
                ]);
            }

            $previousAssignee = $alert->assigned_to;
            $alert->update(['assigned_to' => $assignee->id]);

            $this->recordEvent(
                $alert,
                $actorUserId,
                'assigned',
                $alert->status,
                $alert->status,
                'تم إسناد متابعة التنبيه إلى مستخدم.',
                ['previous_assignee_id' => $previousAssignee, 'assigned_to' => $assignee->id]
            );

            return $alert->refresh();
        });
    }

    public function resolve(StudentAlert $alert, int $actorUserId, ?string $note = null): StudentAlert
    {
        return $this->transition(
            $alert,
            $actorUserId,
            ['new', 'acknowledged', 'in_progress'],
            'resolved',
            'resolved',
            $note ?? 'تمت معالجة التنبيه وإغلاقه.',
            ['resolved_at' => now(), 'resolved_by' => $actorUserId]
        );
    }

    public function dismiss(StudentAlert $alert, int $actorUserId, ?string $note = null): StudentAlert
    {
        return $this->transition(
            $alert,
            $actorUserId,
            ['new', 'acknowledged', 'in_progress'],
            'dismissed',
            'dismissed',
            $note ?? 'تم استبعاد التنبيه بعد المراجعة.',
            []
        );
    }

    public function reopen(StudentAlert $alert, int $actorUserId, ?string $note = null): StudentAlert
    {
        return $this->transition(
            $alert,
            $actorUserId,
            ['resolved', 'dismissed'],
            'new',
            'reopened',
            $note ?? 'أعيد فتح التنبيه لاستكمال المتابعة.',
            [
                'resolved_at' => null,
                'resolved_by' => null,
                'acknowledged_at' => null,
                'acknowledged_by' => null,
                'read_at' => null,
            ]
        );
    }

    private function transition(
        StudentAlert $alert,
        int $actorUserId,
        array $allowedStatuses,
        string $newStatus,
        string $eventType,
        string $note,
        array $extraAttributes
    ): StudentAlert {
        return DB::transaction(function () use (
            $alert,
            $actorUserId,
            $allowedStatuses,
            $newStatus,
            $eventType,
            $note,
            $extraAttributes
        ) {
            $alert = StudentAlert::query()->lockForUpdate()->findOrFail($alert->id);
            $oldStatus = $alert->status;

            if (!in_array($oldStatus, $allowedStatuses, true)) {
                throw ValidationException::withMessages([
                    'status' => 'حالة التنبيه الحالية لا تسمح بتنفيذ هذا الإجراء.',
                ]);
            }

            if ($oldStatus === $newStatus && $eventType === 'acknowledged') {
                return $alert;
            }

            $alert->update(array_merge(['status' => $newStatus], $extraAttributes));

            $this->recordEvent(
                $alert,
                $actorUserId,
                $eventType,
                $oldStatus,
                $newStatus,
                $note
            );

            return $alert->refresh();
        });
    }

    private function recordEvent(
        StudentAlert $alert,
        int $actorUserId,
        string $eventType,
        ?string $fromStatus,
        ?string $toStatus,
        string $note,
        array $metadata = []
    ): void {
        StudentAlertEvent::create([
            'alert_id' => $alert->id,
            'actor_user_id' => $actorUserId,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'note' => $note,
            'metadata' => $metadata === [] ? null : $metadata,
            'occurred_at' => now(),
        ]);
    }
}
