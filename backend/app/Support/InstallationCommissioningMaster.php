<?php

namespace App\Support;

use App\Modules\Core\Models\Organization;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;

/**
 * Idempotent ITC service product with per-watt tier pricing (PerWattTierPricing).
 */
class InstallationCommissioningMaster
{
    public const SKU = 'ITC-SVC-PERWATT';

    /**
     * @return array{organizations: int, created: int, updated: int, skipped: int}
     */
    public static function ensureForAllOrganizations(): array
    {
        $totals = ['organizations' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0];

        Organization::query()->orderBy('id')->each(function (Organization $organization) use (&$totals) {
            $totals['organizations']++;
            $stats = self::ensureForOrganization((int) $organization->id);
            foreach (['created', 'updated', 'skipped'] as $key) {
                $totals[$key] += $stats[$key];
            }
        });

        return $totals;
    }

    /**
     * @return array{created: int, updated: int, skipped: int}
     */
    public static function ensureForOrganization(int $organizationId): array
    {
        ProductCategoryMaster::ensureForOrganization($organizationId);

        $category = ProductCategory::query()
            ->where('organization_id', $organizationId)
            ->where('code', 'ITC')
            ->first();

        if (! $category) {
            return ['created' => 0, 'updated' => 0, 'skipped' => 1];
        }

        $product = Product::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('sku', self::SKU)
            ->first();

        $payload = [
            'organization_id' => $organizationId,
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
        ];

        if (! $product) {
            Product::query()->create($payload);

            return ['created' => 1, 'updated' => 0, 'skipped' => 0];
        }

        if ($product->trashed()) {
            $product->restore();
        }

        $needsTierRefresh = ! is_array($product->specifications)
            || ($product->specifications['pricing_mode'] ?? null) !== PerWattTierPricing::PRICING_MODE
            || empty($product->specifications['watt_price_tiers']);

        $product->fill([
            'category_id' => $category->id,
            'name' => $payload['name'],
            'description' => $payload['description'],
            'unit' => $payload['unit'],
            'is_active' => true,
        ]);

        if ($needsTierRefresh) {
            $product->specifications = $payload['specifications'];
        }

        if ($product->isDirty()) {
            $product->save();

            return ['created' => 0, 'updated' => 1, 'skipped' => 0];
        }

        return ['created' => 0, 'updated' => 0, 'skipped' => 1];
    }
}
