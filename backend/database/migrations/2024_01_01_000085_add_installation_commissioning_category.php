<?php

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Support\PerWattTierPricing;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $organizations = DB::table('organizations')->pluck('id');

        foreach ($organizations as $organizationId) {
            $category = ProductCategory::query()->firstOrCreate(
                [
                    'organization_id' => $organizationId,
                    'code' => 'ITC',
                ],
                [
                    'name' => 'Installation, Testing & Commissioning',
                    'solar_category' => 'service',
                    'is_active' => true,
                ]
            );

            Product::query()->firstOrCreate(
                [
                    'organization_id' => $organizationId,
                    'sku' => 'ITC-SVC-PERWATT',
                ],
                [
                    'category_id' => $category->id,
                    'name' => 'Installation, Testing & Commissioning',
                    'description' => PerWattTierPricing::SERVICE_DESCRIPTION,
                    'unit' => 'W',
                    'standard_cost' => 0,
                    'selling_price' => 0,
                    'vat_rate' => 15,
                    'reorder_level' => 0,
                    'minimum_stock' => 0,
                    'is_active' => true,
                    'specifications' => [
                        'pricing_mode' => PerWattTierPricing::PRICING_MODE,
                        'watt_price_tiers' => PerWattTierPricing::defaultTiers(),
                    ],
                ]
            );
        }
    }

    public function down(): void
    {
        Product::query()->where('sku', 'ITC-SVC-PERWATT')->forceDelete();
        ProductCategory::query()->where('code', 'ITC')->forceDelete();
    }
};
