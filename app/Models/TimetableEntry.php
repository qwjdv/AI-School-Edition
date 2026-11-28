<?php

namespace App\Models;

use App\Services\TimetableIntegrityService;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class TimetableEntry extends Model
{
    public function save(array $options = []): bool
    {
        return DB::transaction(function () use ($options) {
            if (!$this->section_id || !$this->teaching_assignment_id) {
                return parent::save($options);
            }

            $section = Section::query()->findOrFail($this->section_id);
            Branch::query()->whereKey($section->branch_id)->lockForUpdate()->firstOrFail();

            $assignment = TeachingAssignment::query()->findOrFail($this->teaching_assignment_id);
            Staff::query()->whereKey($assignment->teacher_id)->lockForUpdate()->firstOrFail();

            return parent::save($options);
        });
    }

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
