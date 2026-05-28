<?php

namespace Database\Seeders;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Procurement\Models\Supplier;
use App\Support\PerWattTierPricing;
use Illuminate\Database\Seeder;

class InventorySeeder extends Seeder
{
    public function run(): void
    {
        $orgId = app('current_organization_id');

        $categories = [
            ['code' => 'PNL', 'name' => 'Solar Panels', 'solar_category' => 'panel'],
            ['code' => 'INV', 'name' => 'Inverters', 'solar_category' => 'inverter'],
            ['code' => 'BAT', 'name' => 'Batteries', 'solar_category' => 'battery'],
            ['code' => 'STR', 'name' => 'Mounting Structures', 'solar_category' => 'structure'],
            ['code' => 'CBL', 'name' => 'DC/AC Cables', 'solar_category' => 'cable'],
            ['code' => 'CON', 'name' => 'Connectors & Junction Boxes', 'solar_category' => 'connector'],
            ['code' => 'MTR', 'name' => 'Net Meters', 'solar_category' => 'meter'],
            ['code' => 'ACC', 'name' => 'Accessories', 'solar_category' => 'accessory'],
            ['code' => 'ITC', 'name' => 'Installation, Testing & Commissioning', 'solar_category' => 'service'],
        ];

        $categoryMap = [];
        foreach ($categories as $cat) {
            $category = ProductCategory::create(array_merge($cat, [
                'organization_id' => $orgId,
                'is_active' => true,
            ]));
            $categoryMap[$cat['code']] = $category->id;
        }

        $mainWarehouse = Warehouse::create([
            'organization_id' => $orgId,
            'code' => 'WH-MAIN',
            'name' => 'Main Warehouse - Dhaka',
            'type' => 'main',
            'address' => 'Plot 12, Tejgaon Industrial Area, Dhaka',
            'district' => 'Dhaka',
            'is_active' => true,
            'is_default' => true,
        ]);

        Warehouse::create([
            'organization_id' => $orgId,
            'code' => 'WH-SITE',
            'name' => 'Site Warehouse - Dhanmondi',
            'type' => 'site',
            'address' => 'Road 8, Dhanmondi, Dhaka',
            'district' => 'Dhaka',
            'is_active' => true,
            'is_default' => false,
        ]);

        $supplier = Supplier::create([
            'organization_id' => $orgId,
            'code' => 'SUP-00001',
            'name' => 'Longi Solar Bangladesh',
            'contact_person' => 'Karim Ahmed',
            'email' => 'sales@longi-bd.com',
            'phone' => '+8801711223344',
            'address' => 'Gulshan-2, Dhaka',
            'product_categories' => ['PNL', 'INV'],
            'payment_terms' => 'Net 30',
            'payment_terms_days' => 30,
            'is_vat_registered' => true,
            'is_active' => true,
            'status' => 'active',
        ]);

        $products = [
            [
                'sku' => 'PNL-550W-MONO',
                'name' => 'Longi Hi-MO 550W Mono PERC Panel',
                'category_id' => $categoryMap['PNL'],
                'brand' => 'Longi',
                'model' => 'LR5-72HIH-550M',
                'unit' => 'pcs',
                'standard_cost' => 12500.0000,
                'selling_price' => 14500.0000,
                'wattage' => 550.0000,
                'warranty_months' => 300,
                'reorder_level' => 20,
                'minimum_stock' => 10,
                'track_batch' => true,
                'default_supplier_id' => $supplier->id,
                'specifications' => [
                    'cell_type' => 'Mono PERC',
                    'efficiency' => '21.3%',
                    'dimensions' => '2278 x 1134 x 35 mm',
                    'weight_kg' => 27.5,
                    'voc' => '49.85V',
                    'isc' => '13.92A',
                ],
            ],
            [
                'sku' => 'INV-5K-HYB',
                'name' => 'Growatt MIN 5000TL-XH Hybrid Inverter',
                'category_id' => $categoryMap['INV'],
                'brand' => 'Growatt',
                'model' => 'MIN 5000TL-XH',
                'unit' => 'pcs',
                'standard_cost' => 85000.0000,
                'selling_price' => 98000.0000,
                'capacity' => 5.0000,
                'voltage' => 230.0000,
                'warranty_months' => 60,
                'reorder_level' => 5,
                'minimum_stock' => 2,
                'track_serial' => true,
                'default_supplier_id' => $supplier->id,
                'specifications' => [
                    'max_dc_input' => '8000W',
                    'mppt_trackers' => 2,
                    'efficiency' => '98.4%',
                    'battery_compatible' => true,
                    'ip_rating' => 'IP65',
                ],
            ],
            [
                'sku' => 'BAT-5K-LFP',
                'name' => 'Pylontech US5000 4.8kWh LFP Battery',
                'category_id' => $categoryMap['BAT'],
                'brand' => 'Pylontech',
                'model' => 'US5000',
                'unit' => 'pcs',
                'standard_cost' => 95000.0000,
                'selling_price' => 110000.0000,
                'capacity' => 4.8000,
                'voltage' => 48.0000,
                'warranty_months' => 120,
                'reorder_level' => 4,
                'minimum_stock' => 2,
                'track_serial' => true,
                'specifications' => [
                    'chemistry' => 'LiFePO4',
                    'cycle_life' => '6000+ cycles',
                    'dod' => '95%',
                    'weight_kg' => 39.7,
                ],
            ],
            [
                'sku' => 'CBL-4MM-DC',
                'name' => 'Solar DC Cable 4mm² (Red) - 100m Roll',
                'category_id' => $categoryMap['CBL'],
                'brand' => 'RR Kabel',
                'model' => 'SOLAR-4-R',
                'unit' => 'roll',
                'standard_cost' => 4500.0000,
                'selling_price' => 5500.0000,
                'current_rating' => 55.0000,
                'reorder_level' => 10,
                'minimum_stock' => 5,
                'track_batch' => true,
                'specifications' => [
                    'conductor_size' => '4mm²',
                    'color' => 'Red',
                    'length_m' => 100,
                    'temperature_rating' => '90°C',
                    'uv_resistant' => true,
                ],
            ],
            [
                'sku' => 'STR-ROOF-5KW',
                'name' => 'Roof Mount Kit for 5kW System',
                'category_id' => $categoryMap['STR'],
                'brand' => 'Alektra',
                'model' => 'RMK-5000',
                'unit' => 'set',
                'standard_cost' => 18000.0000,
                'selling_price' => 22000.0000,
                'reorder_level' => 3,
                'minimum_stock' => 1,
                'specifications' => [
                    'panel_capacity' => '5kW',
                    'roof_type' => 'RCC/Metal',
                    'material' => 'Galvanized Steel + Aluminum',
                    'wind_load' => '150 km/h',
                    'includes' => ['rails', 'mid clamps', 'end clamps', 'L-feet', 'grounding'],
                ],
            ],
            [
                'sku' => 'ITC-SVC-PERWATT',
                'name' => 'Installation, Testing & Commissioning',
                'description' => PerWattTierPricing::SERVICE_DESCRIPTION,
                'category_id' => $categoryMap['ITC'],
                'unit' => 'W',
                'standard_cost' => 0,
                'selling_price' => 0,
                'vat_rate' => 15,
                'reorder_level' => 0,
                'minimum_stock' => 0,
                'specifications' => [
                    'pricing_mode' => PerWattTierPricing::PRICING_MODE,
                    'watt_price_tiers' => PerWattTierPricing::defaultTiers(),
                ],
            ],
        ];

        foreach ($products as $productData) {
            Product::create(array_merge($productData, [
                'organization_id' => $orgId,
                'is_active' => true,
            ]));
        }

        $this->command?->info('Inventory seeded: ' . count($categories) . ' categories, 2 warehouses, 6 products, 1 supplier.');
    }
}
