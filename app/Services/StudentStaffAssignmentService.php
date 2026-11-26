<?php

namespace App\Services;

use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class StudentStaffAssignmentService
{
    public function findAssignableUser(Student $student, int $userId, string $permission): User
    {
        $user = User::query()->find($userId);

        $isEligible = $user
            && $student->institution_id
            && $student->branch_id
            && Staff::query()
                ->where('user_id', $userId)
                ->where('institution_id', $student->institution_id)
                ->where('branch_id', $student->branch_id)
                ->where('employment_status', 'active')
                ->exists()
            && $user->hasPermission(
                $permission,
                (int) $student->institution_id,
                (int) $student->branch_id
            );

        if (!$isEligible) {
            throw ValidationException::withMessages([
                'assigned_to' => 'يجب اختيار موظف نشط في فرع الطالب ولديه صلاحية متابعة هذه الحالة.',
            ]);
        }

        return $user;
    }
}
