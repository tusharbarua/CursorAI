<?php

namespace Tests\Unit;

use App\Support\PerWattTierPricing;
use PHPUnit\Framework\TestCase;

class PerWattTierPricingTest extends TestCase
{
    public function test_rate_for_watts_uses_default_tiers(): void
    {
        $tiers = PerWattTierPricing::defaultTiers();

        $this->assertSame(7.0, PerWattTierPricing::rateForWatts(6000, $tiers));
        $this->assertSame(6.5, PerWattTierPricing::rateForWatts(6001, $tiers));
        $this->assertSame(6.0, PerWattTierPricing::rateForWatts(15000, $tiers));
        $this->assertSame(5.0, PerWattTierPricing::rateForWatts(35000, $tiers));
        $this->assertSame(4.5, PerWattTierPricing::rateForWatts(75000, $tiers));
        $this->assertSame(4.0, PerWattTierPricing::rateForWatts(150000, $tiers));
    }

    public function test_coerce_tiers_input_rejects_object_object_string(): void
    {
        $this->assertNull(PerWattTierPricing::coerceTiersInput('[object Object],[object Object]'));
    }

    public function test_coerce_tiers_input_parses_json_string(): void
    {
        $json = json_encode([
            ['min_watts' => 0, 'max_watts' => 6000, 'rate_per_watt' => 7],
        ]);

        $tiers = PerWattTierPricing::coerceTiersInput($json);

        $this->assertNotNull($tiers);
        $this->assertSame(7.0, $tiers[0]['rate_per_watt']);
    }
}
