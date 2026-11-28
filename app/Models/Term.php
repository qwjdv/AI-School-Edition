<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Term extends Model
{
    protected $fillable = [
        'academic_year_id',
        'name',
        'term_number',
        'start_date',
        'end_date',
        'is_current',
        'status',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $term): void {
            app(\App\Services\AcademicIntegrityService::class)->validateTerm([
                'id' => $term->exists ? $term->getKey() : null,
                'academic_year_id' => $term->academic_year_id,
                'start_date' => $term->start_date,
                'end_date' => $term->end_date,
            ]);
        });
    }

    protected function casts(): array
    {
        return [
            'term_number' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'is_current' => 'boolean',
        ];
    }

    // السنة الدراسية
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    // اختبارات الفصل الدراسي
    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class, 'term_id');
    }
}
