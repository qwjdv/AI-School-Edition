<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Enrollment extends Model
{
    protected $fillable = [
        'student_id', 'section_id', 'academic_year_id',
        'enrollment_date', 'status', 'notes',
    ];

    protected function casts(): array
    {
        return ['enrollment_date' => 'date'];
    }

    public function save(array $options = []): bool
    {
        return DB::transaction(function () use ($options) {
            if ($this->exists) {
                self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            }

            if ($this->section_id) {
                Section::query()->whereKey($this->section_id)->lockForUpdate()->firstOrFail();
            }

            return parent::save($options);
        });
    }

    protected static function booted(): void
    {
        static::saving(function (self $enrollment): void {
            if ($enrollment->exists && $enrollment->isDirty('section_id')) {
                $latestTransfer = EnrollmentTransfer::query()
                    ->where('enrollment_id', $enrollment->getKey())
                    ->orderByDesc('transfer_date')
                    ->orderByDesc('id')
                    ->first();

                if (!$latestTransfer
                    || (int) $latestTransfer->from_section_id !== (int) $enrollment->getOriginal('section_id')
                    || (int) $latestTransfer->to_section_id !== (int) $enrollment->section_id) {
                    throw ValidationException::withMessages([
                        'section_id' => 'يجب تغيير شعبة التسجيل من خلال خدمة النقل حتى يتم حفظ سجل الانتقال.',
                    ]);
                }
            }

            if ($enrollment->exists
                && $enrollment->isDirty('status')
                && $enrollment->getOriginal('status') === 'active'
                && $enrollment->status !== 'active'
                && StudentTransportAssignment::query()
                    ->where('enrollment_id', $enrollment->getKey())
                    ->where('status', 'active')
                    ->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'يجب إيقاف تكليفات النقل النشطة قبل إنهاء أو إيقاف التسجيل الدراسي.',
                ]);
            }

            if (!$enrollment->exists || $enrollment->isDirty('student_id')) {
                $enrollment->branch_id = Student::query()
                    ->whereKey($enrollment->student_id)
                    ->value('branch_id');
            }

            $scopeChanged = !$enrollment->exists || $enrollment->isDirty([
                'student_id', 'section_id', 'academic_year_id', 'enrollment_date',
            ]);

            if (!$scopeChanged && !$enrollment->isDirty('status')) {
                return;
            }

            if (!$scopeChanged && $enrollment->status !== 'active') {
                return;
            }

            $data = app(\App\Services\AcademicIntegrityService::class)->validateEnrollment([
                'student_id' => $enrollment->student_id,
                'section_id' => $enrollment->section_id,
                'academic_year_id' => $enrollment->academic_year_id,
                'enrollment_date' => $enrollment->enrollment_date,
                'status' => $enrollment->status ?: 'active',
            ]);

            if ($data['status'] !== 'active') {
                return;
            }

            $section = Section::query()->findOrFail($data['section_id']);
            $activeEnrollments = self::query()
                ->where('section_id', $section->id)
                ->where('academic_year_id', $data['academic_year_id'])
                ->where('status', 'active')
                ->when($enrollment->exists, fn ($query) => $query->where('id', '<>', $enrollment->getKey()))
                ->count();

            if ($activeEnrollments >= (int) $section->capacity) {
                throw ValidationException::withMessages([
                    'section_id' => 'الشعبة المحددة وصلت إلى سعتها الاستيعابية.',
                ]);
            }
        });
    }

    /** Determine which section the student belonged to on a given date. */
    public function wasInSectionOnDate(int $sectionId, \DateTimeInterface|string $date): bool
    {
        $date = \Illuminate\Support\Carbon::parse($date)->toDateString();
        $enrollmentDate = $this->enrollment_date?->toDateString();

        if ($enrollmentDate && $date < $enrollmentDate) {
            return false;
        }

        $transfers = $this->transfers()
            ->orderBy('transfer_date')
            ->orderBy('id')
            ->get(['from_section_id', 'to_section_id', 'transfer_date']);

        $currentSectionId = $transfers->isEmpty()
            ? (int) $this->section_id
            : (int) $transfers->first()->from_section_id;
        $previousDate = null;
        $processedAllTransfers = true;

        foreach ($transfers as $transfer) {
            $transferDate = $transfer->transfer_date->toDateString();

            if ($previousDate === $transferDate || (int) $transfer->from_section_id !== $currentSectionId) {
                return false;
            }

            if ($date < $transferDate) {
                $processedAllTransfers = false;
                break;
            }

            $currentSectionId = (int) $transfer->to_section_id;
            $previousDate = $transferDate;
        }

        if ($processedAllTransfers && $transfers->isNotEmpty()
            && $currentSectionId !== (int) $this->section_id) {
            return false;
        }

        return $currentSectionId === $sectionId;
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(EnrollmentTransfer::class);
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class);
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

    public function transportAssignments(): HasMany { return $this->hasMany(StudentTransportAssignment::class); }
    public function libraryLoans(): HasMany { return $this->hasMany(LibraryLoan::class); }
}
