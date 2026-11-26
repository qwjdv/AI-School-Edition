<?php

namespace Tests\Unit;

use App\Models\StudentTransportAssignment;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StudentTransportAssignmentIntegrityTest extends TestCase
{
    public function test_it_rejects_end_date_before_start_date(): void
    {
        $this->expectException(ValidationException::class);

        (new StudentTransportAssignment([
            'start_date' => '2026-10-10',
            'end_date' => '2026-10-09',
            'status' => 'inactive',
        ]))->save();
    }
}
