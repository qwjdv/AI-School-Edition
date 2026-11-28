<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    protected static function booted(): void
    {
        static::creating(function (self $enrollment): void {
            $enrollment->branch_id = Student::query()
                ->whereKey($enrollment->student_id)
                ->value('branch_id');
        });
    }

    /** Determine which section the student belonged to on a given date. */
    public function wasInSectionOnDate(int $sectionId, \\DateTimeInterface|string $date): bool
    {
        $date = \\Illuminate\\Support\\Carbon::parse($date)->toDateString();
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
