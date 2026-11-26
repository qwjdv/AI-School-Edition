<?php

namespace App\Policies;

use App\Models\StudentAlert;
use App\Models\User;
use App\Services\StudentAccessService;

class StudentAlertPolicy
{
    public function view(User $user, StudentAlert $alert): bool
    {
        return $alert->student !== null
            && app(StudentAccessService::class)->canAccess($user, $alert->student, 'alerts.view');
    }

    public function acknowledge(User $user, StudentAlert $alert): bool
    {
        return $alert->student !== null
            && app(StudentAccessService::class)->canAccess($user, $alert->student, 'alerts.acknowledge');
    }

    public function assign(User $user, StudentAlert $alert): bool
    {
        return $alert->student !== null
            && app(StudentAccessService::class)->canAccess($user, $alert->student, 'alerts.assign');
    }

    public function resolve(User $user, StudentAlert $alert): bool
    {
        return $alert->student !== null
            && app(StudentAccessService::class)->canAccess($user, $alert->student, 'alerts.resolve');
    }
}
