<?php

namespace App\Support;

use App\Modules\Core\Models\Organization;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent ITC service product with per-watt tier pricing (PerWattTierPricing).
 *
 * Stable SKU: {@see self::SKU} (organization-scoped unique with organization_id).
 */
class InstallationCommissioningMaster
{
    /** Established catalogue SKU used by seeders, migrations, and frontend pricing helpers. */
    public const SKU = 'ITC-SVC-PERWATT';

    public const NAME = 'Installation, Testing & Commissioning';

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

    /**
     * @return array{created: int, updated: int, restored: int, skipped: int, unchanged: int}
     */
    public static function ensureForOrganization(int $organizationId): array
    {
        ProductCategoryMaster::ensureForOrganization($organizationId);

        $category = ProductCategory::query()
            ->where('organization_id', $organizationId)
            ->where('code', 'ITC')
            ->first();

        if (! $category) {
            return ['created' => 0, 'updated' => 0, 'restored' => 0, 'skipped' => 1, 'unchanged' => 0];
        }

        return DB::transaction(function () use ($organizationId, $category) {
            $outcome = self::upsertProduct($organizationId, (int) $category->id);

            return [
                'created' => $outcome === 'created' ? 1 : 0,
                'updated' => $outcome === 'updated' ? 1 : 0,
                'restored' => $outcome === 'restored' ? 1 : 0,
                'skipped' => $outcome === 'skipped' ? 1 : 0,
                'unchanged' => $outcome === 'unchanged' ? 1 : 0,
            ];
        });
    }

    /**
     * @return 'created'|'updated'|'restored'|'skipped'|'unchanged'
     */
    protected static function upsertProduct(int $organizationId, int $categoryId): string
    {
        $product = self::resolveProduct($organizationId, $categoryId);

        $masterFields = [
            'organization_id' => $organizationId,
            'category_id' => $categoryId,
            'sku' => self::SKU,
            'name' => self::NAME,
            'description' => PerWattTierPricing::SERVICE_DESCRIPTION,
            'unit' => 'W',
            'pricing_method' => ProductPricingMethod::PER_WATT,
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
            Product::query()->create(array_merge($masterFields, [
                'standard_cost' => 0,
                'selling_price' => 0,
            ]));

            return 'created';
        }

        // Adopt legacy row onto the stable SKU only when the SKU slot is free.
        // If another row already owns the SKU, keep that row as the system product.
        if ((string) $product->sku !== self::SKU) {
            $skuOwner = Product::withTrashed()
                ->where('organization_id', $organizationId)
                ->where('sku', self::SKU)
                ->where('id', '!=', $product->id)
                ->first();

            if ($skuOwner) {
                $product = $skuOwner;
            } else {
                $product->sku = self::SKU;
            }
        }

        $wasTrashed = $product->trashed();
        if ($wasTrashed) {
            $product->restore();
        }

        $needsTierRefresh = ! is_array($product->specifications)
            || ($product->specifications['pricing_mode'] ?? null) !== PerWattTierPricing::PRICING_MODE
            || empty($product->specifications['watt_price_tiers']);

        // Master-controlled fields only — preserve user-edited prices and custom tiers.
        $product->fill([
            'category_id' => $categoryId,
            'name' => self::NAME,
            'description' => PerWattTierPricing::SERVICE_DESCRIPTION,
            'unit' => 'W',
            'pricing_method' => ProductPricingMethod::PER_WATT,
            'is_active' => true,
        ]);

        if ($needsTierRefresh) {
            $product->specifications = $masterFields['specifications'];
        }

        $dirty = $product->isDirty();
        if ($dirty) {
            $product->save();
        }

        if ($wasTrashed) {
            return 'restored';
        }

        if ($dirty) {
            return 'updated';
        }

        return 'unchanged';
    }

    /**
     * Prefer the stable SKU; otherwise adopt a legacy same-name product in the ITC category.
     */
    protected static function resolveProduct(int $organizationId, int $categoryId): ?Product
    {
        $bySku = Product::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('sku', self::SKU)
            ->first();

        if ($bySku) {
            return $bySku;
        }

        return Product::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('category_id', $categoryId)
            ->where('name', self::NAME)
            ->orderBy('id')
            ->first();
    }
}
