<?php

namespace App\Models;

use App\Services\TimetableIntegrityService;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TimetableEntry extends Model
{
    protected static function booted(): void
    {
        static::saving(fn (self $entry) => app(TimetableIntegrityService::class)->validate($entry));
    }

    protected $fillable = [
        'teaching_assignment_id',
        'section_id',
        'day_of_week',
        'starts_at',
        'ends_at',
        'room',
        'effective_from',
        'effective_until',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'effective_from' => 'date',
            'effective_until' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function teachingAssignment(): BelongsTo
    {
        return $this->belongsTo(TeachingAssignment::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }
}
