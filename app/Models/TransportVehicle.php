<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransportVehicle extends Model
{
    protected $fillable = ['institution_id', 'branch_id', 'driver_id', 'plate_number', 'vehicle_type', 'capacity', 'status'];

    protected function casts(): array
    {
        return ['capacity' => 'integer'];
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function driver(): BelongsTo { return $this->belongsTo(Staff::class, 'driver_id'); }
    public function assignments(): HasMany { return $this->hasMany(StudentTransportAssignment::class, 'vehicle_id'); }
}
