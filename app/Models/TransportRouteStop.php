<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransportRouteStop extends Model
{
    protected $fillable = ['route_id', 'branch_id', 'name', 'sequence', 'pickup_time'];

    protected function casts(): array
    {
        return ['sequence' => 'integer'];
    }

    public function route(): BelongsTo { return $this->belongsTo(TransportRoute::class, 'route_id'); }
    public function assignments(): HasMany { return $this->hasMany(StudentTransportAssignment::class, 'stop_id'); }
}
