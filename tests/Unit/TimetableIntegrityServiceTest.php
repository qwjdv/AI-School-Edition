<?php

namespace Tests\Unit;

use App\Models\TimetableEntry;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TimetableIntegrityServiceTest extends TestCase
{
    public function test_it_rejects_invalid_weekday(): void
    {
        $this->expectException(ValidationException::class);

        (new TimetableEntry([
            'day_of_week' => 7,
            'starts_at' => '08:00',
            'ends_at' => '09:00',
        ]))->save();
    }

    public function test_it_rejects_invalid_clock_values(): void
    {
        $this->expectException(ValidationException::class);

        (new TimetableEntry([
            'day_of_week' => 1,
            'starts_at' => '25:00',
            'ends_at' => '26:00',
        ]))->save();
    }

    public function test_it_rejects_end_time_before_start_time(): void
    {
        $this->expectException(ValidationException::class);

        (new TimetableEntry([
            'day_of_week' => 1,
            'starts_at' => '10:00',
            'ends_at' => '09:00',
        ]))->save();
    }

    public function test_it_rejects_reversed_effective_dates(): void
    {
        $this->expectException(ValidationException::class);

        (new TimetableEntry([
            'day_of_week' => 1,
            'starts_at' => '08:00',
            'ends_at' => '09:00',
            'effective_from' => '2026-12-10',
            'effective_until' => '2026-12-01',
        ]))->save();
    }
}
