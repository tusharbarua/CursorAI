<?php

use App\Modules\Core\Models\Organization;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Support\PerWattProductPricing;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $products = $this->productDefinitions();

        Organization::query()->each(function (Organization $organization) use ($products) {
            $category = ProductCategory::query()
                ->where('organization_id', $organization->id)
                ->where('code', 'STR')
                ->first();

            if (! $category) {
                return;
            }

            foreach ($products as $productData) {
                Product::query()->firstOrCreate(
                    [
                        'organization_id' => $organization->id,
                        'sku' => $productData['sku'],
                    ],
                    array_merge($productData, [
                        'organization_id' => $organization->id,
                        'category_id' => $category->id,
                        'pricing_method' => PerWattProductPricing::PRICING_METHOD_PER_WATT,
                        'unit' => 'Wp',
                        'brand' => 'Alektra',
                        'standard_cost' => 2.8000,
                        'selling_price' => 3.5000,
                        'vat_rate' => 15,
                        'reorder_level' => 0,
                        'minimum_stock' => 0,
                        'is_active' => true,
                    ])
                );
            }
        });
    }

    public function down(): void
    {
        Product::query()
            ->whereIn('sku', ['MMS-RCC-AT', 'MMS-RCC-EL', 'MMS-MR', 'MMS-LR'])
            ->delete();
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function productDefinitions(): array
    {
        return [
            [
                'sku' => 'MMS-RCC-AT',
                'name' => 'Mounting System (Anchored Type on RCC)',
                'description' => 'MMS - MS Structure with Paint',
                'specifications' => [
                    'wind_zone' => 'BNBC 2020',
                    'surface_treatment' => 'Paint 10µm',
                    'major_components' => 'Standard 70x35mm Purlin; 70x35mm Rafter; 70x35mm Front & Rear Post; 150x150mm Base Plate @ 6mm; SS Royal Bolt; Aluminum Alloy AL6005-T5 Mid Clamp; Aluminum Alloy AL6005-T5 End Clamp; RCC Penetration with Anti-Leakage Protection; Bolts and Accessories',
                    'warranty_years' => '7 Years',
                    'service_life_years' => '15 Years',
                ],
            ],
            [
                'sku' => 'MMS-RCC-EL',
                'name' => 'Mounting System (Anchored Type on RCC) - Elevated',
                'description' => 'MMS - MS Structure with Paint',
                'specifications' => [
                    'wind_zone' => 'BNBC 2020',
                    'surface_treatment' => 'Paint 10µm',
                    'major_components' => 'Standard 70x35mm Purlin; 70x35mm Rafter; 100x50mm Front & Rear Post @5mm; 200x200mm Base Plate @6mm; SS Royal Bolt; Aluminum Alloy AL6005-T5 Mid Clamp; Aluminum Alloy AL6005-T5 End Clamp; RCC Penetration with Anti-Leakage Protection; Bolts and Accessories',
                    'warranty_years' => '7 Years',
                    'service_life_years' => '15 Years',
                ],
            ],
            [
                'sku' => 'MMS-MR',
                'name' => 'Mounting System (Flush Mount on Metal Tin) - MR',
                'description' => 'MMS - Anodized Aluminum Structure',
                'specifications' => [
                    'wind_zone' => 'BNBC 2020',
                    'surface_treatment' => 'Anodized Aluminum 10µm',
                    'material' => 'Aluminum Alloy AL6005-T5',
                    'thickness' => '1.2mm',
                    'major_components' => 'Standard Aluminum Mini Rail; Rail Connector; Mid Clamp; End Clamp; Earthing Clip',
                    'mounting_method' => 'Penetration on Metal Roof / PEB Shed; EPDM Rubber Gasket; Silicone Sealing; Bolts and Accessories',
                    'warranty_years' => '10 Years',
                    'service_life_years' => '20 Years',
                ],
            ],
            [
                'sku' => 'MMS-LR',
                'name' => 'Mounting System (Flush Mount on Metal Tin) - LR',
                'description' => 'MMS - Anodized Aluminum Structure',
                'specifications' => [
                    'wind_zone' => 'BNBC 2020',
                    'surface_treatment' => 'Anodized Aluminum 10µm',
                    'material' => 'Aluminum Alloy AL6005-T5',
                    'thickness' => '1.2mm',
                    'major_components' => 'Standard Aluminum Long Rail (~4700mm); Rail Connector; Mid Clamp; End Clamp; Earthing Clip',
                    'mounting_method' => 'Penetration on Metal Roof / PEB Shed; EPDM Rubber Gasket; Silicone Sealing; Bolts and Accessories',
                    'warranty_years' => '10 Years',
                    'service_life_years' => '20 Years',
                ],
            ],
        ];
    }
};
