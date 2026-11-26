<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    protected $fillable = [
        'institution_id',
        'name',
        'code',
        'address',
        'phone',
        'status',
    ];

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function transportRoutes(): HasMany { return $this->hasMany(TransportRoute::class); }
    public function transportVehicles(): HasMany { return $this->hasMany(TransportVehicle::class); }
    public function libraryBookCopies(): HasMany { return $this->hasMany(LibraryBookCopy::class); }
}
