<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransportRoute extends Model
{
    protected $fillable = ['institution_id', 'branch_id', 'name', 'code', 'direction', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function stops(): HasMany { return $this->hasMany(TransportRouteStop::class, 'route_id')->orderBy('sequence'); }
    public function assignments(): HasMany { return $this->hasMany(StudentTransportAssignment::class, 'route_id'); }
}
