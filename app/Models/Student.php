<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id', 'institution_id', 'branch_id', 'student_no', 'full_name', 'gender',
        'birth_date', 'nationality', 'phone', 'address', 'photo_path', 'status', 'notes',
    ];

    protected function casts(): array
    {
        return ['birth_date' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'guardian_student', 'student_id', 'guardian_id')
            ->using(GuardianStudent::class)
            ->withPivot(['institution_id', 'relationship', 'is_primary', 'can_receive_notifications'])
            ->withTimestamps();
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function riskAssessments(): HasMany
    {
        return $this->hasMany(StudentRiskAssessment::class);
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(StudentAlert::class);
    }

    public function interventions(): HasMany
    {
        return $this->hasMany(StudentIntervention::class);
    }

    public function behaviorRecords(): HasMany
    {
        return $this->hasMany(StudentBehaviorRecord::class);
    }
}
