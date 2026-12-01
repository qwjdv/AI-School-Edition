<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LibraryLoan extends Model
{
    protected $fillable = ['enrollment_id', 'branch_id', 'academic_year_id', 'copy_id', 'loan_date', 'due_date', 'returned_at', 'status'];

    protected function casts(): array
    {
        return ['loan_date' => 'date', 'due_date' => 'date', 'returned_at' => 'date'];
    }

    public function save(array $options = []): bool
    {
        if ($this->status === null) {
            $this->status = $this->exists ? $this->getOriginal('status') : 'borrowed';
        }

        $loanDate = $this->loan_date ? Carbon::parse($this->loan_date) : null;
        $dueDate = $this->due_date ? Carbon::parse($this->due_date) : null;
        $returnedAt = $this->returned_at ? Carbon::parse($this->returned_at) : null;

        if (($loanDate && $dueDate && $dueDate->lt($loanDate))
            || ($returnedAt && $loanDate && $returnedAt->lt($loanDate))
            || (($this->status === 'returned') !== (bool) $returnedAt)
            || !in_array($this->status, ['borrowed', 'returned', 'lost'], true)) {
            throw ValidationException::withMessages(['status' => 'تواريخ الإعارة أو حالتها غير متوافقة.']);
        }

        return DB::transaction(function () use ($options, $loanDate): bool {
            if ($this->exists) {
                $immutableFields = ['enrollment_id', 'branch_id', 'academic_year_id', 'copy_id', 'loan_date'];
                $changedIdentityFields = array_intersect(array_keys($this->getDirty()), $immutableFields);

                if ($changedIdentityFields !== []) {
                    throw ValidationException::withMessages([
                        'loan' => 'لا يمكن تغيير هوية سجل الإعارة بعد إنشائه؛ يشمل ذلك المستعير والفرع والسنة الدراسية والنسخة وتاريخ الإعارة.',
                    ]);
                }
            }

            $copy = LibraryBookCopy::query()->whereKey($this->copy_id)->lockForUpdate()->firstOrFail();
            $enrollment = Enrollment::query()->whereKey($this->enrollment_id)->lockForUpdate()->firstOrFail();
            $year = AcademicYear::query()->whereKey($this->academic_year_id)->lockForUpdate()->firstOrFail();

            if ($this->status === 'borrowed'
                && (!$this->exists || $this->isDirty('status'))
                && $enrollment->status !== 'active') {
                throw ValidationException::withMessages([
                    'enrollment_id' => 'لا يمكن إنشاء إعارة نشطة أو إعادة تفعيلها لتسجيل دراسي غير نشط.',
                ]);
            }

            if (!$loanDate || $loanDate->lt($year->start_date) || $loanDate->gt($year->end_date)
                || ($enrollment->enrollment_date && $loanDate->lt($enrollment->enrollment_date))) {
                throw ValidationException::withMessages([
                    'loan_date' => 'يجب أن يقع تاريخ الإعارة داخل السنة الدراسية وبعد تاريخ تسجيل الطالب.',
                ]);
            }

            if ($this->status === 'borrowed') {
                if (in_array($copy->status, ['lost', 'damaged'], true)) {
                    throw ValidationException::withMessages([
                        'copy_id' => 'لا يمكن إعارة نسخة مفقودة أو تالفة.',
                    ]);
                }

                $anotherActiveLoan = self::query()
                    ->where('copy_id', $copy->id)
                    ->where('status', 'borrowed')
                    ->when($this->exists, fn ($query) => $query->where('id', '<>', $this->getKey()))
                    ->exists();

                if ($anotherActiveLoan) {
                    throw ValidationException::withMessages([
                        'copy_id' => 'هذه النسخة مرتبطة بإعارة نشطة أخرى.',
                    ]);
                }
            }

            $saved = parent::save($options);

            $hasActiveLoan = self::query()
                ->where('copy_id', $copy->id)
                ->where('status', 'borrowed')
                ->exists();

            $nextCopyStatus = $this->status === 'lost'
                ? 'lost'
                : ($hasActiveLoan ? 'loaned' : ($copy->status === 'lost' || $copy->status === 'damaged' ? $copy->status : 'available'));

            if ($copy->status !== $nextCopyStatus) {
                $copy->status = $nextCopyStatus;
                $copy->save();
            }

            return $saved;
        });
    }

    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw ValidationException::withMessages(['loan' => 'لا يمكن حذف سجل إعارة؛ حدّث حالته إلى مُعاد أو مفقود للاحتفاظ بالتاريخ.']);
        });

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

            if (!in_array($loan->status, ['borrowed', 'returned', 'lost'], true)) {
                $errors['status'] = 'حالة الإعارة غير صحيحة.';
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
