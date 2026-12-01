<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransportVehicle extends Model
{
    protected $fillable = ['institution_id', 'branch_id', 'driver_id', 'plate_number', 'vehicle_type', 'capacity', 'status'];

    protected function casts(): array
    {
        return ['capacity' => 'integer'];
    }

    public function save(array $options = []): bool
    {
        if ($this->status === null) {
            $this->status = $this->exists ? $this->getOriginal('status') : 'active';
        }

        return DB::transaction(function () use ($options): bool {
            if ($this->status === 'active' && $this->driver_id) {
                $driver = Staff::query()
                    ->whereKey($this->driver_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($driver->employment_status !== 'active') {
                    throw ValidationException::withMessages([
                        'driver_id' => 'يجب إسناد المركبة النشطة إلى موظف نشط.',
                    ]);
                }
            }

            if ($this->exists) {
                self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            }

            if ((int) $this->capacity < 1) {
                throw ValidationException::withMessages(['capacity' => 'سعة المركبة يجب أن تكون أكبر من صفر.']);
            }

            $activeAssignments = $this->exists
                ? StudentTransportAssignment::query()
                    ->where('vehicle_id', $this->getKey())
                    ->where('status', 'active')
                    ->count()
                : 0;

            if ((int) $this->capacity < $activeAssignments) {
                throw ValidationException::withMessages(['capacity' => 'لا يمكن خفض سعة المركبة إلى أقل من عدد الطلاب المسندين إليها.']);
            }

            if ($this->status !== 'active' && $activeAssignments > 0) {
                throw ValidationException::withMessages(['status' => 'أوقف أو انقل تكليفات الطلاب النشطة قبل تعطيل المركبة.']);
            }

            return parent::save($options);
        });
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function driver(): BelongsTo { return $this->belongsTo(Staff::class, 'driver_id'); }
    public function assignments(): HasMany { return $this->hasMany(StudentTransportAssignment::class, 'vehicle_id'); }
}
