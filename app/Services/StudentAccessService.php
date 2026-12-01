<?php

namespace App\Services;

use App\Models\Staff;
use App\Models\TeachingAssignment;
use App\Models\Student;
use App\Models\User;

class StudentAccessService
{
    public function canAccess(User $user, Student $student, string $permissionSlug): bool
    {
        $student->loadMissing('branch');

        $institutionId = (int) $student->institution_id;
        $branchId = (int) $student->branch_id;

        if ($institutionId <= 0 || $branchId <= 0
            || !$student->branch
            || (int) $student->branch->institution_id !== $institutionId
            || !$user->hasPermission($permissionSlug, $institutionId, $branchId)) {
            return false;
        }

        // Only roles assigned in this student's actual scope may affect access.
        $roles = $user->roles()
            ->where('roles.is_active', true)
            ->whereHas('permissions', fn ($query) => $query->where('permissions.slug', $permissionSlug))
            ->where(function ($query) use ($institutionId, $branchId) {
                $query->where(fn ($scope) => $scope->where('roles.scope', 'platform')
                    ->whereNull('user_roles.institution_id')
                    ->whereNull('user_roles.branch_id'))
                    ->orWhere(fn ($scope) => $scope->where('roles.scope', 'institution')
                        ->where('user_roles.institution_id', $institutionId)
                        ->whereNull('user_roles.branch_id'))
                    ->orWhere(fn ($scope) => $scope->where('roles.scope', 'branch')
                        ->where('user_roles.institution_id', $institutionId)
                        ->where('user_roles.branch_id', $branchId));
            })
            ->pluck('roles.slug')
            ->all();

        if (in_array('platform_admin', $roles, true)) {
            return true;
        }

        if (in_array('student', $roles, true)
            && (int) $student->user_id === (int) $user->id) {
            return true;
        }

        if (in_array('parent', $roles, true)
            && $student->guardians()
                ->where('guardians.user_id', $user->id)
                ->where('guardians.institution_id', $institutionId)
                ->exists()) {
            return true;
        }

        $rolesBeyondRelationship = array_diff($roles, ['parent', 'student']);

        if ($roles !== [] && $rolesBeyondRelationship === []) {
            return false;
        }

        if (in_array('teacher', $roles, true)) {
            $staffIds = Staff::query()
                ->where('user_id', $user->id)
                ->where('institution_id', $institutionId)
                ->where('branch_id', $branchId)
                ->where('employment_status', 'active')
                ->pluck('id');

            if ($staffIds->isNotEmpty()) {
                $assigned = $student->enrollments()
                    ->where('status', 'active')
                    ->whereExists(function ($years) {
                        $years->selectRaw('1')
                            ->from('academic_years')
                            ->whereColumn('academic_years.id', 'enrollments.academic_year_id')
                            ->where('academic_years.is_current', true)
                            ->where('academic_years.status', 'active');
                    })
                    ->whereExists(function ($query) use ($staffIds) {
                        $query->selectRaw('1')
                            ->from('teaching_assignments')
                            ->whereColumn('teaching_assignments.section_id', 'enrollments.section_id')
                            ->whereColumn('teaching_assignments.academic_year_id', 'enrollments.academic_year_id')
                            ->whereIn('teaching_assignments.teacher_id', $staffIds);
                    })
                    ->exists();

                if ($assigned) {
                    return true;
                }
            }

            if (array_diff($roles, ['parent', 'student', 'teacher']) === []) {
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
