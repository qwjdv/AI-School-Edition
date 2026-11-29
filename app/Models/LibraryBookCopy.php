<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LibraryBookCopy extends Model
{
    protected $fillable = ['institution_id', 'branch_id', 'book_id', 'barcode', 'status'];

    public function save(array $options = []): bool
    {
        return DB::transaction(function () use ($options): bool {
            if ($this->exists) {
                self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

                if ($this->isDirty('book_id') && LibraryLoan::query()
                    ->where('copy_id', $this->getKey())
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'book_id' => 'لا يمكن تغيير الكتاب المرتبط بنسخة لها سجل إعارات؛ أنشئ نسخة جديدة للكتاب الآخر.',
                    ]);
                }
            }

            $hasActiveLoan = LibraryLoan::query()
                ->where('copy_id', $this->getKey())
                ->where('status', 'borrowed')
                ->exists();

            if ($hasActiveLoan && $this->status !== 'loaned') {
                throw ValidationException::withMessages(['status' => 'لا يمكن تغيير حالة نسخة مرتبطة بإعارة نشطة.']);
            }

            if (!$hasActiveLoan && $this->status === 'loaned') {
                throw ValidationException::withMessages(['status' => 'لا يمكن تعيين النسخة كمعارة دون وجود إعارة نشطة.']);
            }

            return parent::save($options);
        });
    }

    public function book(): BelongsTo { return $this->belongsTo(LibraryBook::class, 'book_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function loans(): HasMany { return $this->hasMany(LibraryLoan::class, 'copy_id'); }
}
