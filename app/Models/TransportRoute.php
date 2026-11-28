<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransportRoute extends Model
{
    protected $fillable = ['institution_id', 'branch_id', 'name', 'code', 'direction', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function save(array $options = []): bool
    {
        return DB::transaction(function () use ($options): bool {
            if ($this->exists) {
                self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            }

            if (!$this->is_active && StudentTransportAssignment::query()
                ->where('route_id', $this->getKey())
                ->where('status', 'active')
                ->exists()) {
                throw ValidationException::withMessages(['is_active' => 'أوقف تكليفات الطلاب النشطة قبل تعطيل المسار.']);
            }

            return parent::save($options);
        });
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function stops(): HasMany { return $this->hasMany(TransportRouteStop::class, 'route_id')->orderBy('sequence'); }
    public function assignments(): HasMany { return $this->hasMany(StudentTransportAssignment::class, 'route_id'); }
}
