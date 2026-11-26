<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subject extends Model
{
    protected $fillable = [
        'institution_id',
        'name',
        'code',
        'type',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    // المؤسسة التعليمية
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    // تكليفات تدريس المادة
    public function teachingAssignments(): HasMany
    {
        return $this->hasMany(TeachingAssignment::class, 'subject_id');
    }

    // اختبارات المادة
    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class, 'subject_id');
    }
}
