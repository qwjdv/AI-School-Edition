<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Exam extends Model
{
    protected $fillable = [
        'institution_id',
        'section_id',
        'subject_id',
        'academic_year_id',
        'term_id',
        'name',
        'exam_type',
        'exam_date',
        'total_marks',
        'passing_marks',
        'status',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'exam_date' => 'date',
            'total_marks' => 'decimal:2',
            'passing_marks' => 'decimal:2',
        ];
    }

    // المؤسسة التعليمية
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    // الشعبة الدراسية
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    // المادة الدراسية
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    // السنة الدراسية
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    // الفصل الدراسي
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    // درجات الطلاب
    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class);
    }

    // المستخدم الذي أنشأ الاختبار
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
