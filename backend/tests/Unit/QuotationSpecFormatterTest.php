<?php

namespace Tests\Unit;

use App\Support\PerWattTierPricing;
use App\Support\QuotationSpecFormatter;
use PHPUnit\Framework\TestCase;

class QuotationSpecFormatterTest extends TestCase
{
    public function test_customer_entries_hide_internal_pricing_metadata(): void
    {
        $entries = QuotationSpecFormatter::customerEntries([
            'description' => PerWattTierPricing::SERVICE_DESCRIPTION,
            'pricing_mode' => PerWattTierPricing::PRICING_MODE,
            'watt_price_tiers' => PerWattTierPricing::defaultTiers(),
            'system_watts' => 6600,
            'rate_per_watt' => 6.5,
            '_panel_wattage' => 550,
        ]);

        $keys = array_column($entries, 'key');

        $this->assertSame(['description'], $keys);
        $this->assertSame(PerWattTierPricing::SERVICE_DESCRIPTION, $entries[0]['value']);
    }
}
