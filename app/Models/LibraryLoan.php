<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LibraryLoan extends Model
{
    protected $fillable = ['enrollment_id', 'branch_id', 'academic_year_id', 'copy_id', 'loan_date', 'due_date', 'returned_at', 'status'];

    protected function casts(): array
    {
        return ['loan_date' => 'date', 'due_date' => 'date', 'returned_at' => 'date'];
    }

    public function enrollment(): BelongsTo { return $this->belongsTo(Enrollment::class); }
    public function copy(): BelongsTo { return $this->belongsTo(LibraryBookCopy::class, 'copy_id'); }
}
