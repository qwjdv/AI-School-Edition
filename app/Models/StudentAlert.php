<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentAlert extends Model
{
    protected $fillable = [
        'student_id',
        'enrollment_id',
        'risk_assessment_id',
        'recipient_user_id',
        'assigned_to',
        'category',
        'severity',
        'title',
        'message',
        'status',
        'dedupe_key',
        'context',
        'detected_at',
        'read_at',
        'acknowledged_at',
        'resolved_at',
        'acknowledged_by',
        'resolved_by',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'detected_at' => 'datetime',
            'read_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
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

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function interventions(): HasMany
    {
        return $this->hasMany(StudentIntervention::class, 'alert_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(StudentAlertEvent::class, 'alert_id')->orderBy('occurred_at');
    }
}
