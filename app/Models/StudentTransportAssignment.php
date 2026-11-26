<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentTransportAssignment extends Model
{
    protected $fillable = ['enrollment_id', 'branch_id', 'academic_year_id', 'route_id', 'vehicle_id', 'stop_id', 'start_date', 'end_date', 'status'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date'];
    }

    public function enrollment(): BelongsTo { return $this->belongsTo(Enrollment::class); }
    public function route(): BelongsTo { return $this->belongsTo(TransportRoute::class, 'route_id'); }
    public function vehicle(): BelongsTo { return $this->belongsTo(TransportVehicle::class, 'vehicle_id'); }
    public function stop(): BelongsTo { return $this->belongsTo(TransportRouteStop::class, 'stop_id'); }
}
