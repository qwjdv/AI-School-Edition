<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Institution extends Model
{
    protected $fillable = [
        'name',
        'code',
        'address',
        'status',
    ];

    // فروع المؤسسة
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    // السنوات الدراسية
    public function academicYears(): HasMany
    {
        return $this->hasMany(AcademicYear::class);
    }

    // الطلاب
    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    // أولياء الأمور
    public function guardians(): HasMany
    {
        return $this->hasMany(Guardian::class);
    }

    // اختبارات المؤسسة
    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class, 'institution_id');
    }
}
