<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LibraryBookCopy extends Model
{
    protected $fillable = ['institution_id', 'branch_id', 'book_id', 'barcode', 'status'];

    public function book(): BelongsTo { return $this->belongsTo(LibraryBook::class, 'book_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function loans(): HasMany { return $this->hasMany(LibraryLoan::class, 'copy_id'); }
}
