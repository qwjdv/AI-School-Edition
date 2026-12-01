<?php

namespace App\Services;

use App\Models\Section;
use App\Models\TeachingAssignment;
use App\Models\TimetableEntry;
use Illuminate\Validation\ValidationException;

class TimetableIntegrityService
{
    public function validate(TimetableEntry $entry): void
    {
        if ($entry->is_active === null) {
            $entry->is_active = $entry->exists
                ? (bool) $entry->getOriginal('is_active')
                : true;
        }

        $day = filter_var($entry->day_of_week, FILTER_VALIDATE_INT);
        if ($day === false || $day < 0 || $day > 6) {
            $this->reject('day_of_week', 'يجب أن يكون يوم الحصة بين 0 و6.');
        }

        $start = $this->time($entry->starts_at);
        $end = $this->time($entry->ends_at);
        if (!$start || !$end || $start >= $end) {
            $this->reject('ends_at', 'يجب أن يكون وقت نهاية الحصة بعد وقت بدايتها.');
        }

        // Persist a canonical format so SQLite and MySQL compare TIME values consistently.
        $entry->starts_at = $start;
        $entry->ends_at = $end;

        $from = $entry->effective_from ? substr((string) $entry->effective_from, 0, 10) : null;
        $until = $entry->effective_until ? substr((string) $entry->effective_until, 0, 10) : null;
        if ($from && $until && $from > $until) {
            $this->reject('effective_until', 'تاريخ انتهاء الجدول يجب ألا يسبق تاريخ بدايته.');
        }

        if (!$entry->is_active) {
            return;
        }

        $assignment = TeachingAssignment::with(['teacher', 'academicYear'])
            ->find($entry->teaching_assignment_id);
        $section = Section::with('branch')->find($entry->section_id);
        if (!$assignment || !$section) {
            return; // The database foreign keys report missing related records.
        }

        if (!$section->is_active) {
            $this->reject('section_id', 'لا يمكن تفعيل جدول لشعبة غير نشطة.');
        }
        if (!$assignment->teacher || $assignment->teacher->employment_status !== 'active') {
            $this->reject('teaching_assignment_id', 'لا يمكن وضع جدول لمعلم غير نشط.');
        }
        if ((int) $assignment->section_id !== (int) $section->id
            || (int) $assignment->academic_year_id !== (int) $section->academic_year_id) {
            $this->reject('teaching_assignment_id', 'تكليف التدريس لا يطابق الشعبة والسنة المحددتين.');
        }

        $year = $assignment->academicYear;
        if ($year && (($from && $from < $year->start_date->toDateString())
            || ($until && $until > $year->end_date->toDateString()))) {
            $this->reject('effective_from', 'فترة صلاحية الجدول يجب أن تقع داخل السنة الدراسية.');
        }

        $overlaps = TimetableEntry::query()
            ->where('is_active', true)
            ->where('day_of_week', $day)
            ->whereTime('starts_at', '<', $end)
            ->whereTime('ends_at', '>', $start)
            ->when($entry->exists, fn ($query) => $query->where('id', '<>', $entry->id))
            ->where(function ($query) use ($from, $until) {
                if ($from) {
                    $query->where(function ($q) use ($from) {
                        $q->whereNull('effective_until')->orWhere('effective_until', '>=', $from);
                    });
                }
                if ($until) {
                    $query->where(function ($q) use ($until) {
                        $q->whereNull('effective_from')->orWhere('effective_from', '<=', $until);
                    });
                }
            });

        if ($overlaps->clone()->where('section_id', $entry->section_id)->exists()) {
            $this->reject('starts_at', 'يوجد تعارض زمني مع حصة أخرى للشعبة نفسها.');
        }

        if ($overlaps->clone()->whereHas(
            'teachingAssignment',
            fn ($query) => $query->where('teacher_id', $assignment->teacher_id)
        )->exists()) {
            $this->reject('starts_at', 'يوجد تعارض زمني في جدول المعلم.');
        }

        if ($entry->room && trim($entry->room) !== '' && $overlaps->clone()
            ->where('room', trim($entry->room))
            ->whereHas('section', fn ($query) => $query->where('branch_id', $assignment->branch_id))
            ->exists()) {
            $this->reject('room', 'القاعات لا يمكن حجزها لحصتين متداخلتين في الفرع نفسه.');
        }
    }

    private function time(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^(\d{2}:\d{2})(?::\d{2})?$/', $value, $matches)) {
            return null;
        }

        $time = strlen($value) === 5 ? $value.':00' : $value;
        [$hour, $minute, $second] = array_map('intval', explode(':', $time));

        return $hour <= 23 && $minute <= 59 && $second <= 59 ? $time : null;
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
