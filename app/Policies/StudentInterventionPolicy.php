<?php

namespace App\Policies;

use App\Models\StudentIntervention;
use App\Models\User;
use App\Services\StudentAccessService;

class StudentInterventionPolicy
{
    public function view(User $user, StudentIntervention $intervention): bool
    {
        return $intervention->student !== null
            && app(StudentAccessService::class)->canAccess($user, $intervention->student, 'risk.view');
    }
}
