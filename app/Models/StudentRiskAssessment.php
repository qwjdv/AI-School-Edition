<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentRiskAssessment extends Model
{
    protected $fillable = [
        'student_id',
        'enrollment_id',
        'risk_level',
        'risk_score',
        'confidence_score',
        'period_start',
        'period_end',
        'indicators',
        'explanation',
        'recommended_actions',
        'model_version',
        'assessed_at',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'risk_score' => 'integer',
            'confidence_score' => 'decimal:2',
            'period_start' => 'date',
            'period_end' => 'date',
            'indicators' => 'array',
            'recommended_actions' => 'array',
            'assessed_at' => 'datetime',
            'reviewed_at' => 'datetime',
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

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function interventions(): HasMany
    {
        return $this->hasMany(StudentIntervention::class, 'risk_assessment_id');
    }
}
