<?php

namespace App\Services;

use App\Models\Staff;
use App\Models\StudentAlert;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class StudentAlertQueryService
{
    /**
     * Apply tenant and teaching-assignment visibility in SQL before pagination.
     */
    public function forUser(User $user): Builder
    {
        $roles = $user->roles()
            ->where('roles.is_active', true)
            ->whereHas('permissions', fn ($query) => $query->where('permissions.slug', 'alerts.view'))
            ->get(['roles.id', 'roles.slug', 'roles.scope']);

        $query = StudentAlert::query()->with([
            'student:id,full_name,institution_id,branch_id',
            'riskAssessment:id,risk_level,risk_score,confidence_score,assessed_at',
            'assignee:id,name',
        ]);

        if ($roles->contains(fn ($role) => $role->scope === 'platform'
            && $role->pivot->institution_id === null
            && $role->pivot->branch_id === null)) {
            return $query;
        }

        $hasVisibilityRule = false;

        $query->where(function (Builder $visible) use ($roles, $user, &$hasVisibilityRule) {
            foreach ($roles as $role) {
                $institutionId = $role->pivot->institution_id;
                $branchId = $role->pivot->branch_id;

                if (!$institutionId || !in_array($role->scope, ['institution', 'branch'], true)
                    || ($role->scope === 'branch' && !$branchId)) {
                    continue;
                }

                if ($role->slug === 'parent') {
                    $hasVisibilityRule = true;
                    $visible->orWhereHas('student', function (Builder $students) use ($user, $institutionId, $branchId, $role) {
                        $students->where('institution_id', $institutionId)
                            ->whereHas('guardians', function (Builder $guardians) use ($user, $institutionId) {
                                $guardians->where('guardians.user_id', $user->id)
                                    ->where('guardians.institution_id', $institutionId);
                            });

                        if ($role->scope === 'branch') {
                            $students->where('branch_id', $branchId);
                        }
                    });

                    continue;
                }

                if ($role->slug === 'student') {
                    $hasVisibilityRule = true;
                    $visible->orWhereHas('student', function (Builder $students) use ($user, $institutionId, $branchId, $role) {
                        $students->where('institution_id', $institutionId)
                            ->where('user_id', $user->id);

                        if ($role->scope === 'branch') {
                            $students->where('branch_id', $branchId);
                        }
                    });

                    continue;
                }

                if ($role->slug === 'teacher') {
                    if (!$branchId) {
                        continue;
                    }

                    $staffIds = Staff::query()
                        ->where('user_id', $user->id)
                        ->where('institution_id', $institutionId)
                        ->where('branch_id', $branchId)
                        ->where('employment_status', 'active')
                        ->pluck('id');

                    if ($staffIds->isEmpty()) {
                        continue;
                    }

                    $hasVisibilityRule = true;
                    $visible->orWhere(function (Builder $teacherAlerts) use ($institutionId, $branchId, $staffIds) {
                        $teacherAlerts->whereHas('student', function (Builder $students) use ($institutionId, $branchId) {
                            $students->where('institution_id', $institutionId)
                                ->where('branch_id', $branchId);
                        })->whereHas('enrollment', function (Builder $enrollments) use ($staffIds) {
                            $enrollments->where('enrollments.status', 'active')
                                ->whereExists(function ($years) {
                                    $years->selectRaw('1')
                                        ->from('academic_years')
                                        ->whereColumn('academic_years.id', 'enrollments.academic_year_id')
                                        ->where('academic_years.is_current', true)
                                        ->where('academic_years.status', 'active');
                                })
                                ->whereExists(function ($assignments) use ($staffIds) {
                                    $assignments->selectRaw('1')
                                        ->from('teaching_assignments')
                                        ->whereColumn('teaching_assignments.section_id', 'enrollments.section_id')
                                        ->whereColumn('teaching_assignments.academic_year_id', 'enrollments.academic_year_id')
                                        ->whereIn('teaching_assignments.teacher_id', $staffIds);
                                });
                        });
                    });

                    continue;
                }

                $hasVisibilityRule = true;
                $visible->orWhereHas('student', function (Builder $students) use ($role, $institutionId, $branchId) {
                    $students->where('institution_id', $institutionId);

                    if ($role->scope === 'branch') {
                        $students->where('branch_id', $branchId);
                    }
                });
            }
        });

        // An empty nested where is omitted by Laravel's query builder.
        // Fail closed when no eligible role produced a visibility condition.
        if (!$hasVisibilityRule) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }
}
