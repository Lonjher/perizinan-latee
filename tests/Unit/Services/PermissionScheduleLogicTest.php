<?php

namespace Tests\Unit\Services;

use App\Enums\RegulationStatus;
use App\Enums\ViolationType;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class PermissionScheduleLogicTest extends TestCase
{
    public function test_enums_expose_expected_domain_values(): void
    {
        $this->assertSame('aktif', RegulationStatus::AKTIF()->value);
        $this->assertNotEmpty(ViolationType::LAMBAT_KEMBALI()->value);
        $this->assertSame(
            strtolower(ViolationType::LAMBAT_KEMBALI()->value),
            ViolationType::LAMBAT_KEMBALI()->value
        );
    }

    public function test_overdue_day_calculation_uses_reference_date_without_mutation(): void
    {
        $referenceDate = CarbonImmutable::parse('2026-12-18');
        $effectiveEndDate = CarbonImmutable::parse('2026-12-15');

        $overdueDays = (int) $effectiveEndDate->diffInDays($referenceDate, false);

        $this->assertSame(3, $overdueDays);
        $this->assertSame('2026-12-18', $referenceDate->toDateString());
    }
}