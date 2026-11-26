<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherProfile extends Model
{
    protected $primaryKey = 'staff_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'staff_id',
        'specialization',
        'qualification',
    ];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }
}