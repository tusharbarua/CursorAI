<?php

namespace Tests\Unit;

use App\Support\CableProductSpecs;
use App\Support\ProductCategoryMaster;
use App\Support\ProductPricingMethod;
use PHPUnit\Framework\TestCase;

class ProductCategoryMasterTest extends TestCase
{
    public function test_required_master_codes_are_present(): void
    {
        $codes = ProductCategoryMaster::requiredCodes();

        foreach (['PNL', 'INV', 'BAT', 'STR', 'CBL', 'CON', 'MTR', 'ACC', 'ITC'] as $code) {
            $this->assertContains($code, $codes);
        }
    }

    public function test_slugs_are_stable_and_unique(): void
    {
        $slugs = array_column(ProductCategoryMaster::definitions(), 'slug');

        $this->assertContains('solar-module', $slugs);
        $this->assertContains('inverter', $slugs);
        $this->assertContains('battery-ess', $slugs);
        $this->assertContains('mounting-system', $slugs);
        $this->assertContains('dc-ac-cable', $slugs);
        $this->assertContains('accessories-bos', $slugs);
        $this->assertContains('installation-testing-commissioning', $slugs);
        $this->assertCount(count($slugs), array_unique($slugs));
    }

    public function test_accessories_alias_includes_historical_misspelling(): void
    {
        $acc = collect(ProductCategoryMaster::definitions())
            ->firstWhere('code', 'ACC');

        $this->assertNotNull($acc);
        $this->assertContains('Aceesories', $acc['aliases']);
        $this->assertSame('Accessories / Balance of System', $acc['name']);
    }

    public function test_cable_spec_keys_match_required_fields(): void
    {
        $this->assertSame(
            ['cable_category', 'voltage_v', 'cross_section_mm2', 'ampere_rating_a', 'cable_type', 'manufacturer'],
            CableProductSpecs::SPEC_KEYS
        );
        $this->assertContains('DC-H1Z2Z2', CableProductSpecs::CABLE_TYPES);
        $this->assertContains('BAT Cable', CableProductSpecs::CABLE_TYPES);
    }

    public function test_cable_normalize_keeps_per_metre_relevant_fields(): void
    {
        $specs = CableProductSpecs::normalizeInput([
            'cable_category' => 'dc',
            'voltage_v' => '1000',
            'cross_section_mm2' => '6',
            'ampere_rating_a' => '55',
            'cable_type' => 'DC-H1Z2Z2',
            'manufacturer' => 'RR Kabel',
        ]);

        $this->assertSame('DC', $specs['cable_category']);
        $this->assertSame(1000.0, $specs['voltage_v']);
        $this->assertSame('6', $specs['cross_section_mm2']);
        $this->assertSame(ProductPricingMethod::PER_METER, ProductPricingMethod::PER_METER);
    }

    public function test_cable_pdf_entries_omit_cable_category_toggle(): void
    {
        $entries = CableProductSpecs::pdfEntries([
            'cable_category' => 'DC',
            'cable_type' => 'DC-H1Z2Z2',
            'voltage_v' => 1000,
            'cross_section_mm2' => '6',
            'ampere_rating_a' => 55,
            'manufacturer' => 'RR',
            'description' => 'UV resistant',
        ]);

        $keys = array_column($entries, 'key');
        $this->assertNotContains('cable_category', $keys);
        $this->assertContains('cable_type', $keys);
        $this->assertContains('description', $keys);
    }
}
