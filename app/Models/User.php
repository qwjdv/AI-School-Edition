<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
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

    public function notifications(): MorphMany
    {
        return $this->morphMany(DatabaseNotification::class, 'notifiable')->latest();
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')->using(UserRole::class)
            ->withPivot(['institution_id', 'branch_id'])
            ->withTimestamps();
    }

    public function hasPermission(
        string $permissionSlug,
        ?int $institutionId = null,
        ?int $branchId = null
    ): bool {
        return $this->roles()
            ->where('roles.is_active', true)
            ->whereHas('permissions', fn ($query) => $query->where('permissions.slug', $permissionSlug))
            ->where(function ($query) use ($institutionId, $branchId) {
                $query->where(fn ($scope) => $scope->where('roles.scope', 'platform')
                    ->whereNull('user_roles.institution_id')
                    ->whereNull('user_roles.branch_id'));

                if ($institutionId !== null) {
                    $query->orWhere(fn ($scope) => $scope->where('roles.scope', 'institution')
                        ->where('user_roles.institution_id', $institutionId)
                        ->whereNull('user_roles.branch_id'));
                }

                if ($institutionId !== null && $branchId !== null) {
                    $query->orWhere(fn ($scope) => $scope->where('roles.scope', 'branch')
                        ->where('user_roles.institution_id', $institutionId)
                        ->where('user_roles.branch_id', $branchId));
                }
            })
            ->exists();
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(UserDeviceToken::class);
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'recorded_by');
    }

    public function examsCreated(): HasMany
    {
        return $this->hasMany(Exam::class, 'created_by');
    }

    public function gradesEntered(): HasMany
    {
        return $this->hasMany(Grade::class, 'entered_by');
    }

    public function receivedStudentAlerts(): HasMany
    {
        return $this->hasMany(StudentAlert::class, 'recipient_user_id');
    }

    public function assignedStudentAlerts(): HasMany
    {
        return $this->hasMany(StudentAlert::class, 'assigned_to');
    }

    public function reviewedStudentRiskAssessments(): HasMany
    {
        return $this->hasMany(StudentRiskAssessment::class, 'reviewed_by');
    }

    public function assignedStudentInterventions(): HasMany
    {
        return $this->hasMany(StudentIntervention::class, 'assigned_to');
    }

    public function createdStudentInterventions(): HasMany
    {
        return $this->hasMany(StudentIntervention::class, 'created_by');
    }

    public function studentAlertEvents(): HasMany
    {
        return $this->hasMany(StudentAlertEvent::class, 'actor_user_id');
    }

    public function recordedStudentBehavior(): HasMany
    {
        return $this->hasMany(StudentBehaviorRecord::class, 'recorded_by');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_user_id');
    }
}
