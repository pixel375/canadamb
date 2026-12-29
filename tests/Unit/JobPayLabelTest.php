<?php

namespace Tests\Unit;

use App\Models\JobPosting;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class JobPayLabelTest extends TestCase
{
    public static function compensation(): array
    {
        return [
            'hourly' => ['hour', 2500, 2500, '$25/hour'],
            'hourly range' => ['hour', 2600, 3000, '$26–$30/hour'],
            'annual' => ['year', 6500000, 6500000, '$65,000/year'],
            'hourly cents' => ['hour', 2550, 2550, '$25.50/hour'],
            'annual range' => ['year', 6050025, 6500000, '$60,500.25–$65,000/year'],
            'zero' => ['hour', 0, 0, '$0/hour'],
            'undisclosed' => [null, null, null, null],
            'incomplete' => ['hour', 2500, null, null],
        ];
    }

    #[DataProvider('compensation')]
    public function test_pay_is_displayed_compactly(?string $unit, ?int $minimum, ?int $maximum, ?string $label): void
    {
        $job = new JobPosting(['pay_unit' => $unit, 'pay_min' => $minimum, 'pay_max' => $maximum]);

        $this->assertSame($label, $job->payLabel());
    }
}
