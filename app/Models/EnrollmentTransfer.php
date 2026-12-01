<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class EnrollmentTransfer extends Model
{
    public function save(array $options = []): bool
    {
        if ($this->exists) {
            return parent::save($options);
        }

        return DB::transaction(function () use ($options): bool {
            $enrollment = Enrollment::query()
                ->whereKey($this->enrollment_id)
                ->lockForUpdate()
                ->firstOrFail();

            Section::query()
                ->whereIn('id', [$this->from_section_id, $this->to_section_id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $saved = parent::save($options);

            $enrollment->update(['section_id' => $this->to_section_id]);

            return $saved;
        });
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw ValidationException::withMessages([
                'transfer' => 'لا يمكن تعديل سجل انتقال محفوظ؛ صحح الحالة بعملية انتقال جديدة موثقة.',
            ]);
        });

        static::deleting(function (): void {
            throw ValidationException::withMessages(['transfer' => 'لا يمكن حذف سجل انتقال دراسي؛ يجب الحفاظ على تاريخ الشعب.']);
        });

        static::creating(function (self $transfer): void {
            $enrollment = Enrollment::query()->with('academicYear', 'section.schoolClass')->findOrFail($transfer->enrollment_id);
            $from = Section::query()->with('schoolClass')->findOrFail($transfer->from_section_id);
            $to = Section::query()->with('schoolClass')->findOrFail($transfer->to_section_id);
            $date = Carbon::parse($transfer->transfer_date)->startOfDay();

            if ($enrollment->status !== 'active'
                || (int) $enrollment->section_id !== (int) $from->id) {
                throw ValidationException::withMessages([
                    'from_section_id' => 'الشعبة المصدر يجب أن تطابق الشعبة الحالية لتسجيل الطالب النشط.',
                ]);
            }

            if ($from->id === $to->id || !(bool) $to->is_active
                || (int) $from->branch_id !== (int) $enrollment->branch_id
                || (int) $to->branch_id !== (int) $enrollment->branch_id
                || (int) $from->academic_year_id !== (int) $enrollment->academic_year_id
                || (int) $to->academic_year_id !== (int) $enrollment->academic_year_id
                || (int) $from->class_id !== (int) $to->class_id) {
                throw ValidationException::withMessages([
                    'to_section_id' => 'الشعب المصدر والهدف يجب أن تكونا من الصف والفرع والسنة نفسها، والهدف نشطاً.',
                ]);
            }

            $year = $enrollment->academicYear;
            if (!$year || $date->lt($year->start_date->copy()->startOfDay())
                || $date->gt($year->end_date->copy()->endOfDay())
                || $date->lt(Carbon::parse($enrollment->enrollment_date)->startOfDay())
                || $date->gt(now()->startOfDay())) {
                throw ValidationException::withMessages([
                    'transfer_date' => 'تاريخ النقل يجب أن يقع داخل السنة الدراسية وبعد التسجيل، وألا يكون مستقبلياً.',
                ]);
            }

            $targetEnrollmentCount = Enrollment::query()
                ->where('section_id', $to->id)
                ->where('academic_year_id', $enrollment->academic_year_id)
                ->where('status', 'active')
                ->whereKeyNot($enrollment->id)
                ->count();

            if ($targetEnrollmentCount >= (int) $to->capacity) {
                throw ValidationException::withMessages([
                    'to_section_id' => 'الشعبة المستهدفة وصلت إلى سعتها الاستيعابية.',
                ]);
            }

            $lastDate = self::query()->where('enrollment_id', $enrollment->id)->max('transfer_date');
            if ($lastDate !== null && $date->lte(Carbon::parse($lastDate)->startOfDay())) {
                throw ValidationException::withMessages([
                    'transfer_date' => 'يجب أن يكون تاريخ النقل بعد آخر انتقال مسجل.',
                ]);
            }

            $transfer->branch_id = $enrollment->branch_id;
            $transfer->academic_year_id = $enrollment->academic_year_id;
        });
    }

    protected $fillable = [
        'enrollment_id',
        'from_section_id',
        'to_section_id',
        'transferred_by',
        'transfer_date',
        'reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'transfer_date' => 'date',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function fromSection(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'from_section_id');
    }

    public function toSection(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'to_section_id');
    }

    public function transferredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transferred_by');
    }
}
