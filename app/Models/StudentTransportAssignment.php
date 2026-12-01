<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentTransportAssignment extends Model
{
    protected $fillable = ['enrollment_id', 'branch_id', 'academic_year_id', 'route_id', 'vehicle_id', 'stop_id', 'start_date', 'end_date', 'status'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date'];
    }

    public function save(array $options = []): bool
    {
        if ($this->status === null) {
            $this->status = $this->exists ? $this->getOriginal('status') : 'active';
        }

        if (!$this->start_date || ($this->end_date && Carbon::parse($this->end_date)->lt(Carbon::parse($this->start_date)))) {
            throw ValidationException::withMessages(['end_date' => 'يجب إدخال تاريخ بداية صحيح، وألا يسبق تاريخ الانتهاء تاريخ البداية.']);
        }

        return DB::transaction(function () use ($options): bool {
            if ($this->exists) {
                $immutableFields = [
                    'enrollment_id',
                    'branch_id',
                    'academic_year_id',
                    'route_id',
                    'vehicle_id',
                    'stop_id',
                    'start_date',
                ];
                $changedIdentityFields = array_intersect(array_keys($this->getDirty()), $immutableFields);

                if ($changedIdentityFields !== []) {
                    throw ValidationException::withMessages([
                        'assignment' => 'لا يمكن تغيير هوية تكليف النقل بعد إنشائه؛ أنشئ تكليفاً جديداً بعد إيقاف التكليف السابق.',
                    ]);
                }
            }

            $route = TransportRoute::query()->whereKey($this->route_id)->lockForUpdate()->firstOrFail();
            $enrollment = Enrollment::query()->whereKey($this->enrollment_id)->lockForUpdate()->firstOrFail();
            $vehicle = null;
            $year = AcademicYear::query()->whereKey($this->academic_year_id)->lockForUpdate()->firstOrFail();

            if ($this->status === 'active' && $enrollment->status !== 'active') {
                throw ValidationException::withMessages([
                    'enrollment_id' => 'لا يمكن إسناد النقل النشط إلى تسجيل دراسي غير نشط.',
                ]);
            }

            if ($this->start_date && $enrollment->enrollment_date
                && Carbon::parse($this->start_date)->lt($enrollment->enrollment_date)) {
                throw ValidationException::withMessages(['start_date' => 'لا يمكن بدء النقل قبل تاريخ تسجيل الطالب.']);
            }

            if (Carbon::parse($this->start_date)->lt($year->start_date)
                || Carbon::parse($this->start_date)->gt($year->end_date)
                || ($this->end_date && (Carbon::parse($this->end_date)->lt($year->start_date)
                    || Carbon::parse($this->end_date)->gt($year->end_date)))) {
                throw ValidationException::withMessages(['start_date' => 'يجب أن تقع فترة النقل داخل حدود السنة الدراسية.']);
            }

            if ($this->vehicle_id) {
                $vehicle = TransportVehicle::query()->whereKey($this->vehicle_id)->lockForUpdate()->firstOrFail();
            }

            if ($this->status === 'active') {
                if (!$route->is_active) {
                    throw ValidationException::withMessages(['route_id' => 'لا يمكن إسناد طالب إلى مسار غير نشط.']);
                }

                if ((int) $route->branch_id !== (int) $enrollment->branch_id) {
                    throw ValidationException::withMessages(['route_id' => 'المسار لا يتبع فرع تسجيل الطالب.']);
                }

                if ($vehicle) {
                    if ($vehicle->status !== 'active' || (int) $vehicle->capacity < 1) {
                        throw ValidationException::withMessages(['vehicle_id' => 'المركبة غير نشطة أو سعتها غير صالحة.']);
                    }

                    $assignedCount = self::query()
                        ->where('vehicle_id', $vehicle->id)
                        ->where('status', 'active')
                        ->when($this->exists, fn ($query) => $query->where('id', '<>', $this->getKey()))
                        ->count();

                    if ($assignedCount >= (int) $vehicle->capacity) {
                        throw ValidationException::withMessages(['vehicle_id' => 'وصلت المركبة إلى سعتها الاستيعابية.']);
                    }
                }

                if ($this->stop_id && !\App\Models\TransportRouteStop::query()
                    ->whereKey($this->stop_id)->where('route_id', $route->id)->exists()) {
                    throw ValidationException::withMessages(['stop_id' => 'نقطة التوقف لا تتبع المسار المحدد.']);
                }
            }

            return parent::save($options);
        });
    }

    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw ValidationException::withMessages(['assignment' => 'لا يمكن حذف سجل تكليف نقل؛ غيّر حالته إلى غير نشط للاحتفاظ بالتاريخ.']);
        });

        static::saving(function (self $assignment): void {
            if (!$assignment->start_date) {
                throw ValidationException::withMessages(['start_date' => 'تاريخ بداية النقل مطلوب.']);
            }

            if ($assignment->start_date && $assignment->end_date
                && Carbon::parse($assignment->end_date)->lt(Carbon::parse($assignment->start_date))) {
                throw ValidationException::withMessages([
                    'end_date' => 'تاريخ انتهاء النقل يجب ألا يسبق تاريخ البداية.',
                ]);
            }
        });
    }

    public function enrollment(): BelongsTo { return $this->belongsTo(Enrollment::class); }
    public function route(): BelongsTo { return $this->belongsTo(TransportRoute::class, 'route_id'); }
    public function vehicle(): BelongsTo { return $this->belongsTo(TransportVehicle::class, 'vehicle_id'); }
    public function stop(): BelongsTo { return $this->belongsTo(TransportRouteStop::class, 'stop_id'); }
}
