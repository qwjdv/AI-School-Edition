<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentIntervention extends Model
{
    protected $fillable = [
        'student_id',
        'enrollment_id',
        'risk_assessment_id',
        'alert_id',
        'assigned_to',
        'created_by',
        'intervention_type',
        'title',
        'description',
        'status',
        'planned_at',
        'due_at',
        'started_at',
        'completed_at',
        'next_review_at',
        'outcome',
        'effectiveness',
    ];

    protected function casts(): array
    {
        return [
            'planned_at' => 'datetime',
            'due_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'next_review_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function riskAssessment(): BelongsTo
    {
        return $this->belongsTo(StudentRiskAssessment::class);
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(StudentAlert::class, 'alert_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
