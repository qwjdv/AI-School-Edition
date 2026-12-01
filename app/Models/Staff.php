<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Staff extends Model
{
    use SoftDeletes;

    protected $table = 'staff';

    protected $fillable = [
        'institution_id',
        'branch_id',
        'user_id',
        'job_title',
        'hire_date',
        'employment_status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'hire_date' => 'date',
        ];
    }

    public function save(array $options = []): bool
    {
        return DB::transaction(function () use ($options): bool {
            if ($this->exists) {
                static::withTrashed()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            }

            if ($this->exists
                && $this->isDirty('employment_status')
                && $this->employment_status !== 'active'
                && $this->hasActiveOperationalAssignments()) {
                throw ValidationException::withMessages([
                    'employment_status' => 'يجب إيقاف تكليفات التدريس ومركبات النقل النشطة قبل تعطيل الموظف.',
                ]);
            }

            return parent::save($options);
        });
    }

    protected static function booted(): void
    {
        static::deleting(function (self $staff): void {
            if ($staff->hasActiveOperationalAssignments()) {
                throw ValidationException::withMessages([
                    'staff' => 'لا يمكن حذف موظف مرتبط بجدول تدريس أو مركبة نقل نشطة؛ أوقف التكليفات أولاً.',
                ]);
            }
        });
    }

    private function hasActiveOperationalAssignments(): bool
    {
        $hasActiveVehicle = TransportVehicle::query()
            ->where('driver_id', $this->getKey())
            ->where('status', 'active')
            ->exists();

        if ($hasActiveVehicle) {
            return true;
        }

        $today = now()->toDateString();

        return DB::table('timetable_entries')
            ->join('teaching_assignments', 'teaching_assignments.id', '=', 'timetable_entries.teaching_assignment_id')
            ->join('academic_years', 'academic_years.id', '=', 'teaching_assignments.academic_year_id')
            ->where('teaching_assignments.teacher_id', $this->getKey())
            ->where('timetable_entries.is_active', true)
            ->whereDate('academic_years.end_date', '>=', $today)
            ->where(function ($query) use ($today) {
                $query->whereNull('timetable_entries.effective_until')
                    ->orWhereDate('timetable_entries.effective_until', '>=', $today);
            })
            ->exists();
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function teacherProfile(): HasOne
    {
        return $this->hasOne(TeacherProfile::class, 'staff_id');
    }

    public function teachingAssignments(): HasMany
    {
        return $this->hasMany(TeachingAssignment::class, 'teacher_id');
    }

    public function transportVehicles(): HasMany { return $this->hasMany(TransportVehicle::class, 'driver_id'); }
}
