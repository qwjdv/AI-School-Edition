<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Enrollment extends Model
{
    protected $fillable = [
        'student_id',
        'section_id',
        'academic_year_id',
        'enrollment_date',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'enrollment_date' => 'date',
        ];
    }

    // الطالب
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    // الشعبة الدراسية
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    // السنة الدراسية
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    // سجل نقل الطالب
    public function transfers(): HasMany
    {
        return $this->hasMany(EnrollmentTransfer::class);
    }

    // سجلات الحضور
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    // درجات الطالب
    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class);
    }
}
