<?php

namespace App\Services;

use App\Models\Staff;
use App\Models\TeachingAssignment;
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

        $activeRoleSlugs = $user->roles()
            ->where('roles.is_active', true)
            ->pluck('roles.slug')
            ->all();

        // A parent role grants access only through an explicit guardian link.
        // Additional roles are evaluated independently within their own scope.
        if (in_array('parent', $activeRoleSlugs, true)
            && $student->guardians()
                ->where('guardians.user_id', $user->id)
                ->where('guardians.institution_id', $institutionId)
                ->exists()) {
            return true;
        }

        $hasNonParentRole = count(array_diff($activeRoleSlugs, ['parent'])) > 0;

        if (in_array('parent', $activeRoleSlugs, true) && !$hasNonParentRole) {
            return false;
        }

        // A teacher role is limited to active teaching assignments.
        if (in_array('teacher', $activeRoleSlugs, true)) {
            $staffIds = Staff::query()
                ->where('user_id', $user->id)
                ->where('institution_id', $institutionId)
                ->where('branch_id', $branchId)
                ->where('employment_status', 'active')
                ->pluck('id');

            if ($staffIds->isNotEmpty()) {
                $studentEnrollments = $student->enrollments()
                    ->where('status', 'active')
                    ->get(['section_id', 'academic_year_id']);

                foreach ($studentEnrollments as $enrollment) {
                    $assigned = TeachingAssignment::query()
                        ->whereIn('teacher_id', $staffIds)
                        ->where('section_id', $enrollment->section_id)
                        ->where('academic_year_id', $enrollment->academic_year_id)
                        ->exists();

                    if ($assigned) {
                        return true;
                    }
                }
            }

            // A teacher-only account cannot browse students outside its classes.
            $rolesBeyondParentAndTeacher = array_diff($activeRoleSlugs, ['parent', 'teacher']);

            if (count($rolesBeyondParentAndTeacher) === 0) {
                return false;
            }
        }

        return true;
    }

    public function authorize(User $user, Student $student, string $permissionSlug): void
    {
        abort_unless($this->canAccess($user, $student, $permissionSlug), 403);
    }
}
