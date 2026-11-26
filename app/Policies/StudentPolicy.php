<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\User;
use App\Services\StudentAccessService;

class StudentPolicy
{
    public function view(User $user, Student $student): bool
    {
        return app(StudentAccessService::class)->canAccess($user, $student, 'students.view');
    }

    public function update(User $user, Student $student): bool
    {
        return app(StudentAccessService::class)->canAccess($user, $student, 'students.update');
    }
}
