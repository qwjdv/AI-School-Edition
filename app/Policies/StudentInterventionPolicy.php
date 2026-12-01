<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\StudentIntervention;
use App\Models\User;
use App\Services\StudentAccessService;

class StudentInterventionPolicy
{
    public function view(User $user, StudentIntervention $intervention): bool
    {
        return $intervention->student !== null
            && app(StudentAccessService::class)->canAccess($user, $intervention->student, 'interventions.view');
    }

    public function create(User $user, Student $student): bool
    {
        return app(StudentAccessService::class)->canAccess($user, $student, 'interventions.manage');
    }

    public function update(User $user, StudentIntervention $intervention): bool
    {
        return $intervention->student !== null
            && app(StudentAccessService::class)->canAccess($user, $intervention->student, 'interventions.manage');
    }

    public function start(User $user, StudentIntervention $intervention): bool
    {
        return $this->canWorkOnIntervention($user, $intervention);
    }

    public function complete(User $user, StudentIntervention $intervention): bool
    {
        return $this->canWorkOnIntervention($user, $intervention);
    }

    public function cancel(User $user, StudentIntervention $intervention): bool
    {
        return $this->update($user, $intervention);
    }

    private function canWorkOnIntervention(User $user, StudentIntervention $intervention): bool
    {
        if (!$intervention->student) {
            return false;
        }

        $access = app(StudentAccessService::class);

        if (!$access->canAccess($user, $intervention->student, 'interventions.view')) {
            return false;
        }

        return (int) $intervention->assigned_to === (int) $user->id
            || $access->canAccess($user, $intervention->student, 'interventions.manage');
    }
}
