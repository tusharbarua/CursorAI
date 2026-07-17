<?php

namespace App\Support;

use App\Modules\Core\Models\Organization;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;

/**
 * Idempotent master definitions for mounting-structure (MMS) catalogue products.
 * Source of truth: migration 2026_05_28_000006_seed_mounting_structure_per_watt_products.
 */
class MountingStructureMaster
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function productDefinitions(): array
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

    /**
     * @return array{created: int, updated: int, restored: int, skipped: int, unchanged: int}
     */
    public static function ensureForOrganization(int $organizationId): array
    {
        $stats = ['created' => 0, 'updated' => 0, 'restored' => 0, 'skipped' => 0, 'unchanged' => 0];

        $category = ProductCategory::query()
            ->where('organization_id', $organizationId)
            ->where('code', 'STR')
            ->first();

        if (! $category) {
            $stats['skipped'] = count(self::productDefinitions());

            return $stats;
        }

        foreach (self::productDefinitions() as $productData) {
            if (empty($productData['sku'])) {
                $stats['skipped']++;
                continue;
            }

            $product = Product::withTrashed()
                ->where('organization_id', $organizationId)
                ->where('sku', $productData['sku'])
                ->first();

            $payload = array_merge($productData, [
                'organization_id' => $organizationId,
                'category_id' => $category->id,
                'sku' => $productData['sku'],
                'pricing_method' => PerWattProductPricing::PRICING_METHOD_PER_WATT,
                'unit' => 'Wp',
                'brand' => 'Alektra',
                'standard_cost' => 2.8000,
                'selling_price' => 3.5000,
                'vat_rate' => 15,
                'reorder_level' => 0,
                'minimum_stock' => 0,
                'is_active' => true,
            ]);

            if (! $product) {
                Product::query()->create($payload);
                $stats['created']++;
                continue;
            }

            $wasTrashed = $product->trashed();
            if ($wasTrashed) {
                $product->restore();
            }

            // Master-controlled fields only — preserve user-edited prices.
            $product->fill([
                'category_id' => $category->id,
                'name' => $payload['name'],
                'description' => $payload['description'],
                'specifications' => $payload['specifications'],
                'pricing_method' => $payload['pricing_method'],
                'unit' => $payload['unit'],
                'is_active' => true,
            ]);

            $dirty = $product->isDirty();
            if ($dirty) {
                $product->save();
            }

            if ($wasTrashed) {
                $stats['restored']++;
            } elseif ($dirty) {
                $stats['updated']++;
            } else {
                $stats['unchanged']++;
            }
        }

        return $stats;
    }

    /**
     * @return array{organizations: int, created: int, updated: int, restored: int, skipped: int, unchanged: int}
     */
    public static function ensureForAllOrganizations(): array
    {
        $totals = [
            'organizations' => 0,
            'created' => 0,
            'updated' => 0,
            'restored' => 0,
            'skipped' => 0,
            'unchanged' => 0,
        ];

        Organization::query()->orderBy('id')->each(function (Organization $organization) use (&$totals) {
            $totals['organizations']++;
            $stats = self::ensureForOrganization((int) $organization->id);
            foreach (['created', 'updated', 'restored', 'skipped', 'unchanged'] as $key) {
                $totals[$key] += $stats[$key];
            }
        });

        return $totals;
    }
}
