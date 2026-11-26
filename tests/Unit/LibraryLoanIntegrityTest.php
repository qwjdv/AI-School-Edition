<?php

namespace Tests\Unit;

use App\Models\LibraryLoan;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LibraryLoanIntegrityTest extends TestCase
{
    public function test_it_rejects_due_date_before_loan_date(): void
    {
        $this->expectException(ValidationException::class);

        (new LibraryLoan([
            'loan_date' => '2026-10-10',
            'due_date' => '2026-10-09',
            'status' => 'borrowed',
        ]))->save();
    }

    public function test_it_rejects_return_date_before_loan_date(): void
    {
        $this->expectException(ValidationException::class);

        (new LibraryLoan([
            'loan_date' => '2026-10-10',
            'due_date' => '2026-10-20',
            'returned_at' => '2026-10-09',
            'status' => 'returned',
        ]))->save();
    }

    public function test_returned_status_requires_return_date(): void
    {
        $this->expectException(ValidationException::class);

        (new LibraryLoan([
            'loan_date' => '2026-10-10',
            'due_date' => '2026-10-20',
            'status' => 'returned',
        ]))->save();
    }
}
