<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    // الأدوار المسندة للمستخدم ضمن نطاق المؤسسة أو الفرع
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')
            ->withPivot(['institution_id', 'branch_id'])
            ->withTimestamps();
    }

    // التحقق من امتلاك صلاحية ضمن النطاق المطلوب
    public function hasPermission(
        string $permissionSlug,
        ?int $institutionId = null,
        ?int $branchId = null
    ): bool {
        return $this->roles()
            ->where('roles.is_active', true)
            ->whereHas('permissions', function ($query) use ($permissionSlug) {
                $query->where('permissions.slug', $permissionSlug);
            })
            ->where(function ($query) use ($institutionId, $branchId) {
                // صلاحيات المنصة العامة
                $query->where(function ($scope) {
                    $scope->where('roles.scope', 'platform')
                        ->whereNull('user_roles.institution_id')
                        ->whereNull('user_roles.branch_id');
                });

                // صلاحيات المؤسسة
                if ($institutionId !== null) {
                    $query->orWhere(function ($scope) use ($institutionId) {
                        $scope->where('roles.scope', 'institution')
                            ->where('user_roles.institution_id', $institutionId)
                            ->whereNull('user_roles.branch_id');
                    });
                }

                // صلاحيات الفرع داخل المؤسسة المحددة
                if ($institutionId !== null && $branchId !== null) {
                    $query->orWhere(function ($scope) use ($institutionId, $branchId) {
                        $scope->where('roles.scope', 'branch')
                            ->where('user_roles.institution_id', $institutionId)
                            ->where('user_roles.branch_id', $branchId);
                    });
                }
            })
            ->exists();
    }

    // سجلات الحضور التي سجلها المستخدم
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'recorded_by');
    }

    // الاختبارات التي أنشأها المستخدم
    public function examsCreated(): HasMany
    {
        return $this->hasMany(Exam::class, 'created_by');
    }

    // الدرجات التي أدخلها المستخدم
    public function gradesEntered(): HasMany
    {
        return $this->hasMany(Grade::class, 'entered_by');
    }
}
