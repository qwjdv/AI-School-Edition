<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Validation\ValidationException;

class UserRole extends Pivot
{
    protected $table = 'user_roles';

    public $incrementing = true;

    protected $fillable = [
        'user_id',
        'role_id',
        'institution_id',
        'branch_id',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $assignment): void {
            $role = Role::query()->findOrFail($assignment->role_id);

            $valid = match ($role->scope) {
                'platform' => $assignment->institution_id === null && $assignment->branch_id === null,
                'institution' => $assignment->institution_id !== null && $assignment->branch_id === null,
                'branch' => $assignment->institution_id !== null && $assignment->branch_id !== null,
                default => false,
            };

            if (!$valid) {
                throw ValidationException::withMessages([
                    'role_id' => 'نطاق إسناد الدور لا يطابق نطاق الدور المحدد.',
                ]);
            }

            if ($role->scope === 'branch') {
                $branchInstitutionId = Branch::query()
                    ->whereKey($assignment->branch_id)
                    ->value('institution_id');

                if ($branchInstitutionId === null
                    || (int) $branchInstitutionId !== (int) $assignment->institution_id) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'الفرع المحدد لا يتبع المؤسسة المحددة في إسناد الدور.',
                    ]);
                }
            }
        });
    }
}
