<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LibraryBook extends Model
{
    protected $fillable = ['institution_id', 'isbn', 'title', 'author', 'publisher', 'publication_year', 'category'];

    protected function casts(): array
    {
        return ['publication_year' => 'integer'];
    }

    public function copies(): HasMany { return $this->hasMany(LibraryBookCopy::class, 'book_id'); }
}
