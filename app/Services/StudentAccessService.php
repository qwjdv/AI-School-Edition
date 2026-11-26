<?php

namespace App\Services;

use App\Models\Staff;
use App\Models\Student;
use App\Models\User;

class StudentAccessService
{
    /**
     * Check permission and tenant scope before exposing a student's data.
     * Controllers and policies should call this service for every student resource.
     */
    public function canAccess(User $user, Student $student, string $permissionSlug): bool
    {
        $student->loadMissing('branch');

        $institutionId = (int) $student->institution_id;
        $branchId = (int) $student->branch_id;

        if ($institutionId <= 0 || $branchId <= 0
            || !$student->branch
            || (int) $student->branch->institution_id !== $institutionId) {
            return false;
        }

        if (!$user->hasPermission($permissionSlug, $institutionId, $branchId)) {
            return false;
        }

        // A parent may access only a student explicitly linked to their guardian account.
        if ($user->roles()->where('roles.slug', 'parent')->exists()) {
            return $student->guardians()
                ->where('guardians.user_id', $user->id)
                ->where('guardians.institution_id', $institutionId)
                ->exists();
        }

        // Teachers may access only students in sections assigned to their staff profile.
        if ($user->roles()->where('roles.slug', 'teacher')->exists()) {
            $staffIds = Staff::query()
                ->where('user_id', $user->id)
                ->where('institution_id', $institutionId)
                ->where('branch_id', $branchId)
                ->where('employment_status', 'active')
                ->pluck('id');

            if ($staffIds->isEmpty()) {
                return false;
            }

            $studentEnrollments = $student->enrollments()
                ->where('status', 'active')
                ->get(['section_id', 'academic_year_id']);

            if ($studentEnrollments->isEmpty()) {
                return false;
            }

            foreach ($studentEnrollments as $enrollment) {
                $assigned = \App\Models\TeachingAssignment::query()
                    ->whereIn('teacher_id', $staffIds)
                    ->where('section_id', $enrollment->section_id)
                    ->where('academic_year_id', $enrollment->academic_year_id)
                    ->exists();

                if ($assigned) {
                    return true;
                }
            }

            return false;
        }

        return true;
    }

    public function authorize(User $user, Student $student, string $permissionSlug): void
    {
        abort_unless($this->canAccess($user, $student, $permissionSlug), 403);
    }
}
