<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class LibraryLoan extends Model
{
    protected $fillable = ['enrollment_id', 'branch_id', 'academic_year_id', 'copy_id', 'loan_date', 'due_date', 'returned_at', 'status'];

    protected function casts(): array
    {
        return ['loan_date' => 'date', 'due_date' => 'date', 'returned_at' => 'date'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $loan): void {
            $errors = [];
            $loanDate = $loan->loan_date ? Carbon::parse($loan->loan_date) : null;
            $dueDate = $loan->due_date ? Carbon::parse($loan->due_date) : null;
            $returnedAt = $loan->returned_at ? Carbon::parse($loan->returned_at) : null;

            if ($loanDate && $dueDate && $dueDate->lt($loanDate)) {
                $errors['due_date'] = 'The due date must be on or after the loan date.';
            }

            if ($returnedAt && $loanDate && $returnedAt->lt($loanDate)) {
                $errors['returned_at'] = 'The return date must be on or after the loan date.';
            }

            if (($loan->status === 'returned') !== (bool) $returnedAt) {
                $errors['returned_at'] = 'A returned loan must have a return date, and an active or lost loan must not.';
            }

            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
        });
    }

    public function enrollment(): BelongsTo { return $this->belongsTo(Enrollment::class); }
    public function copy(): BelongsTo { return $this->belongsTo(LibraryBookCopy::class, 'copy_id'); }
}
