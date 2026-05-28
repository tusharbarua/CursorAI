<?php

namespace Tests\Unit;

use App\Support\EnvironmentalImpactCalculator;
use PHPUnit\Framework\TestCase;

class EnvironmentalImpactCalculatorTest extends TestCase
{
    public function test_calculates_metrics_for_10_kwp_system(): void
    {
        $calculator = new EnvironmentalImpactCalculator(
            new \App\Modules\Sales\Services\InstallationPricingService()
        );

        $impact = $calculator->fromCapacityKwp(10);

        $this->assertSame(10.0, $impact['system_size_kwp']);
        $this->assertSame(12700, $impact['annual_generation_kwh']);
        $this->assertSame(9144, $impact['co2_offset_kg']);
        $this->assertSame(9.14, $impact['co2_offset_ton']);
        $this->assertSame(435, $impact['trees_equivalent']);
        $this->assertSame(4.6, $impact['flights_avoided']);
    }
}
