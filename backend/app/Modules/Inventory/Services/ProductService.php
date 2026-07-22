<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Exceptions\DeletedProductSkuConflictException;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Procurement\Models\GrnItem;
use App\Modules\Procurement\Models\PurchaseOrderLine;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Models\QuotationLine;
use App\Services\AuditService;
use App\Support\BatteryProductSpecs;
use App\Support\CableProductSpecs;
use App\Support\InverterProductSpecs;
use App\Support\PerMeterProductPricing;
use App\Support\ProductPricingMethod;
use App\Support\ProductSku;
use App\Support\SolarPanelProductSpecs;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductService
{
    public function generateSku(int $organizationId, ?int $categoryId = null): string
    {
        $prefix = 'PRD';

        if ($categoryId) {
            $category = ProductCategory::find($categoryId);
            if ($category) {
                $prefix = strtoupper(substr($category->code, 0, 3));
            }
        }

        $sequence = Product::withTrashed()
            ->where('organization_id', $organizationId)
            ->count() + 1;

        do {
            $sku = ProductSku::normalize($prefix.'-'.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT));
            $exists = Product::withTrashed()
                ->where('organization_id', $organizationId)
                ->whereRaw('LOWER(BTRIM(sku)) = ?', [ProductSku::comparisonKey($sku)])
                ->exists();
            $sequence++;
        } while ($exists);

        return (string) $sku;
    }

    public function create(int $organizationId, array $data): Product
    {
        return DB::transaction(function () use ($organizationId, $data) {
            $data['sku'] = ProductSku::normalize($data['sku'] ?? null);

            if ($data['sku'] === null) {
                $data['sku'] = $this->generateSku($organizationId, $data['category_id'] ?? null);
            } else {
                $this->assertSkuAvailable($organizationId, $data['sku']);
            }

            $data['organization_id'] = $organizationId;
            $data = $this->applyCategoryDefaults($data);

            return Product::create($data);
        });
    }

    public function update(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data) {
            if (array_key_exists('sku', $data)) {
                $data['sku'] = ProductSku::normalize($data['sku']);

                if ($data['sku'] !== null) {
                    $this->assertSkuAvailable(
                        (int) $product->organization_id,
                        $data['sku'],
                        (int) $product->id
                    );
                }
            }

            $data = $this->applyCategoryDefaults(array_merge(
                ['category_id' => $data['category_id'] ?? $product->category_id],
                $data
            ));

            $product->update($data);

            return $product->fresh(['category', 'defaultSupplier', 'inventoryAccount']);
        });
    }

    /**
     * Soft-delete (archive) a product. Referenced products are also deactivated.
     *
     * @return array{archived: bool, referenced: bool}
     */
    public function delete(Product $product): array
    {
        $referenced = $this->isReferenced($product);

        if ($referenced) {
            $product->update(['is_active' => false]);
        }

        $product->delete();

        AuditService::logSensitiveAction(
            event: 'product.archived',
            module: 'inventory',
            model: $product,
            oldValues: ['sku' => $product->sku, 'is_active' => $product->is_active],
            newValues: ['deleted_at' => now()->toIso8601String()],
            description: $referenced
                ? "Archived referenced product {$product->sku}"
                : "Archived product {$product->sku}"
        );

        return [
            'archived' => true,
            'referenced' => $referenced,
        ];
    }

    /**
     * Restore a soft-deleted product, preserving its historical ID and relationships.
     *
     * @throws DeletedProductSkuConflictException
     * @throws ValidationException
     */
    public function restore(Product $product): Product
    {
        if (! $product->trashed()) {
            return $product->fresh(['category', 'defaultSupplier', 'inventoryAccount']) ?? $product;
        }

        return DB::transaction(function () use ($product) {
            $normalizedSku = ProductSku::normalize($product->sku);
            $comparisonKey = ProductSku::comparisonKey($normalizedSku);

            if ($comparisonKey !== null) {
                $activeConflict = Product::query()
                    ->where('organization_id', $product->organization_id)
                    ->whereNull('deleted_at')
                    ->whereRaw('LOWER(BTRIM(sku)) = ?', [$comparisonKey])
                    ->where('id', '!=', $product->id)
                    ->first();

                if ($activeConflict) {
                    throw ValidationException::withMessages([
                        'sku' => [
                            "Cannot restore: an active product already uses SKU {$normalizedSku}.",
                        ],
                    ]);
                }
            }

            $previousDeletedAt = $product->deleted_at?->toIso8601String();
            $product->restore();
            $product->update([
                'is_active' => true,
                'sku' => $normalizedSku,
            ]);

            AuditService::logSensitiveAction(
                event: 'product.restored',
                module: 'inventory',
                model: $product,
                oldValues: ['deleted_at' => $previousDeletedAt],
                newValues: ['sku' => $product->sku, 'is_active' => true],
                description: "Restored product {$product->sku}"
            );

            return $product->fresh(['category', 'defaultSupplier', 'inventoryAccount']);
        });
    }

    /**
     * @throws DeletedProductSkuConflictException
     * @throws ValidationException
     */
    public function assertSkuAvailable(int $organizationId, string $sku, ?int $ignoreProductId = null): void
    {
        $sku = ProductSku::normalize($sku);
        $comparisonKey = ProductSku::comparisonKey($sku);
        if ($comparisonKey === null) {
            return;
        }

        $active = Product::query()
            ->where('organization_id', $organizationId)
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(BTRIM(sku)) = ?', [$comparisonKey])
            ->when($ignoreProductId, fn ($q) => $q->where('id', '!=', $ignoreProductId))
            ->first();

        if ($active) {
            throw ValidationException::withMessages([
                'sku' => ["An active product already uses SKU {$sku}."],
            ]);
        }

        $deleted = Product::onlyTrashed()
            ->where('organization_id', $organizationId)
            ->whereRaw('LOWER(BTRIM(sku)) = ?', [$comparisonKey])
            ->when($ignoreProductId, fn ($q) => $q->where('id', '!=', $ignoreProductId))
            ->first();

        if ($deleted) {
            throw new DeletedProductSkuConflictException($deleted);
        }
    }

    public function isReferenced(Product $product): bool
    {
        return QuotationLine::query()->where('product_id', $product->id)->exists()
            || PurchaseOrderLine::query()->where('product_id', $product->id)->exists()
            || GrnItem::query()->where('product_id', $product->id)->exists()
            || InvoiceLine::query()->where('product_id', $product->id)->exists()
            || StockMovement::query()->where('product_id', $product->id)->exists();
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = Product::query()
            ->where('organization_id', $organizationId)
            ->with(['category', 'defaultSupplier']);

        $trashed = $filters['trashed'] ?? null;
        if ($trashed === 'only' || $trashed === '1' || $trashed === 1 || $trashed === true) {
            $query->onlyTrashed();
        } elseif ($trashed === 'with') {
            $query->withTrashed();
        }

        if ($search = $filters['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('sku', 'ilike', "%{$search}%")
                    ->orWhere('brand', 'ilike', "%{$search}%")
                    ->orWhere('description', 'ilike', "%{$search}%")
                    ->orWhere('specifications->manufacturer', 'ilike', "%{$search}%")
                    ->orWhere('specifications->cable_type', 'ilike', "%{$search}%")
                    ->orWhere('specifications->cable_category', 'ilike', "%{$search}%")
                    ->orWhere('specifications->cross_section_mm2', 'ilike', "%{$search}%")
                    ->orWhere('specifications->battery_type', 'ilike', "%{$search}%")
                    ->orWhere('specifications->model_number', 'ilike', "%{$search}%")
                    ->orWhere('specifications->origin', 'ilike', "%{$search}%")
                    ->orWhere('specifications->voltage_level_type', 'ilike', "%{$search}%")
                    ->orWhere('specifications->inverter_type', 'ilike', "%{$search}%")
                    ->orWhere('specifications->brand', 'ilike', "%{$search}%")
                    ->orWhere('specifications->model', 'ilike', "%{$search}%")
                    ->orWhere('specifications->capacity_kw', 'ilike', "%{$search}%")
                    ->orWhere('specifications->efficiency_percent', 'ilike', "%{$search}%");
            });
        }

        if ($cableCategory = $filters['cable_category'] ?? null) {
            $query->where('specifications->cable_category', strtoupper((string) $cableCategory));
        }

        if ($voltage = $filters['voltage_v'] ?? null) {
            $query->where('specifications->voltage_v', (string) (float) $voltage);
        }

        if ($crossSection = $filters['cross_section_mm2'] ?? null) {
            $query->where('specifications->cross_section_mm2', (string) $crossSection);
        }

        if ($manufacturer = $filters['manufacturer'] ?? null) {
            $query->where('specifications->manufacturer', 'ilike', '%' . $manufacturer . '%');
        }

        if ($cableType = $filters['cable_type'] ?? null) {
            $query->where('specifications->cable_type', $cableType);
        }

        if ($batteryType = $filters['battery_type'] ?? null) {
            $query->where('specifications->battery_type', $batteryType);
        }

        if ($voltageLevelType = $filters['voltage_level_type'] ?? null) {
            $query->where('specifications->voltage_level_type', $voltageLevelType);
        }

        if ($storedEnergy = $filters['stored_energy_kwh'] ?? null) {
            $query->where('specifications->stored_energy_kwh', (string) (float) $storedEnergy);
        }

        if ($origin = $filters['origin'] ?? null) {
            $query->where('specifications->origin', 'ilike', '%' . $origin . '%');
        }

        if ($modelNumber = $filters['model_number'] ?? null) {
            $query->where('specifications->model_number', 'ilike', '%' . $modelNumber . '%');
        }

        if ($inverterType = $filters['inverter_type'] ?? null) {
            $query->where('specifications->inverter_type', $inverterType);
        }

        if ($brand = $filters['brand'] ?? null) {
            $query->where(function ($q) use ($brand) {
                $q->where('brand', 'ilike', '%' . $brand . '%')
                    ->orWhere('specifications->brand', 'ilike', '%' . $brand . '%');
            });
        }

        if ($model = $filters['model'] ?? null) {
            $query->where(function ($q) use ($model) {
                $q->where('model', 'ilike', '%' . $model . '%')
                    ->orWhere('specifications->model', 'ilike', '%' . $model . '%');
            });
        }

        if ($capacityKw = $filters['capacity_kw'] ?? null) {
            $query->where('specifications->capacity_kw', (string) (float) $capacityKw);
        }

        if ($wattage = $filters['wattage'] ?? null) {
            $query->where('wattage', (float) $wattage);
        }

        if ($efficiencyPercent = $filters['efficiency_percent'] ?? null) {
            $query->where('specifications->efficiency_percent', (string) (float) $efficiencyPercent);
        }

        if ($categoryId = $filters['category_id'] ?? null) {
            $query->where('category_id', $categoryId);
        }

        if (isset($filters['is_active'])) {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        $sort = $filters['sort'] ?? 'sku';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $query->orderBy($column, $direction);

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function applyCategoryDefaults(array $data): array
    {
        if (empty($data['category_id'])) {
            return $data;
        }

        $category = ProductCategory::query()->find($data['category_id']);

        if (PerMeterProductPricing::isCableCategory($category)) {
            return $this->applyCableCategoryDefaults($data);
        }

        if (BatteryProductSpecs::isBatteryCategory($category)) {
            return $this->applyBatteryCategoryDefaults($data);
        }

        if (InverterProductSpecs::isInverterCategory($category)) {
            return $this->applyInverterCategoryDefaults($data);
        }

        if (SolarPanelProductSpecs::isPanelCategory($category)) {
            return $this->applyPanelCategoryDefaults($data);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function applyCableCategoryDefaults(array $data): array
    {
        $data['pricing_method'] = $data['pricing_method'] ?? ProductPricingMethod::PER_METER;
        $data['unit'] = $data['unit'] ?? 'm';

        $cableSpecs = CableProductSpecs::normalizeInput($data);
        unset(
            $data['cable_category'],
            $data['voltage_v'],
            $data['cross_section_mm2'],
            $data['ampere_rating_a'],
            $data['cable_type'],
            $data['manufacturer']
        );

        if ($cableSpecs !== []) {
            $existingSpecs = is_array($data['specifications'] ?? null) ? $data['specifications'] : [];
            $data['specifications'] = array_merge($existingSpecs, $cableSpecs);
        }

        if (empty($data['name']) && $cableSpecs !== []) {
            $data['name'] = CableProductSpecs::suggestedName($cableSpecs);
        }

        if (($data['pricing_method'] ?? null) === ProductPricingMethod::PER_METER && empty($data['unit'])) {
            $data['unit'] = 'm';
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function applyBatteryCategoryDefaults(array $data): array
    {
        $data['unit'] = BatteryProductSpecs::PRODUCT_UNIT;

        $batterySpecs = BatteryProductSpecs::normalizeInput($data);

        foreach (BatteryProductSpecs::INPUT_KEYS as $key) {
            unset($data[$key]);
        }

        if ($batterySpecs !== []) {
            $existingSpecs = is_array($data['specifications'] ?? null) ? $data['specifications'] : [];
            $data['specifications'] = array_merge($existingSpecs, $batterySpecs);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function applyInverterCategoryDefaults(array $data): array
    {
        $inverterSpecs = InverterProductSpecs::normalizeInput($data);

        foreach (InverterProductSpecs::INPUT_KEYS as $key) {
            unset($data[$key]);
        }

        $existingSpecs = is_array($data['specifications'] ?? null) ? $data['specifications'] : [];
        $existingSpecs = InverterProductSpecs::mergeLegacySpecs($existingSpecs);

        if ($inverterSpecs !== []) {
            $data['specifications'] = array_merge($existingSpecs, $inverterSpecs, ['_solar_category' => 'inverter']);
        } else {
            $data['specifications'] = array_merge($existingSpecs, ['_solar_category' => 'inverter']);
        }

        if (($data['specifications']['inverter_type'] ?? null) === 'Ongrid') {
            unset(
                $data['specifications']['battery_input_voltage_v'],
                $data['specifications']['backup_power_capacity_kw'],
                $data['specifications']['hybrid_voltage_level']
            );
        }
        if (($data['specifications']['inverter_type'] ?? null) === 'Offgrid') {
            unset($data['specifications']['hybrid_voltage_level']);
        }

        if (! empty($data['specifications']['brand'])) {
            $data['brand'] = $data['specifications']['brand'];
        }

        if (! empty($data['specifications']['model'])) {
            $data['model'] = $data['specifications']['model'];
        }

        if (isset($data['specifications']['capacity_kw'])) {
            $data['capacity'] = $data['specifications']['capacity_kw'];
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function applyPanelCategoryDefaults(array $data): array
    {
        if (isset($data['wattage']) && $data['wattage'] !== '') {
            $data['wattage'] = (float) $data['wattage'];
        }

        $panelSpecs = SolarPanelProductSpecs::normalizeInput($data);

        foreach (SolarPanelProductSpecs::INPUT_KEYS as $key) {
            unset($data[$key]);
        }

        $existingSpecs = is_array($data['specifications'] ?? null) ? $data['specifications'] : [];
        $existingSpecs = SolarPanelProductSpecs::mergeLegacySpecs($existingSpecs);

        if ($panelSpecs !== []) {
            $data['specifications'] = array_merge($existingSpecs, $panelSpecs);
        } else {
            $data['specifications'] = $existingSpecs;
        }

        if (! empty($panelSpecs['brand'])) {
            $data['brand'] = $panelSpecs['brand'];
        } elseif (! empty($data['brand'])) {
            $data['specifications']['brand'] = trim((string) $data['brand']);
        }

        if (! empty($panelSpecs['model'])) {
            $data['model'] = $panelSpecs['model'];
        } elseif (! empty($data['model'])) {
            $data['specifications']['model'] = trim((string) $data['model']);
        }

        $data['unit'] = $data['unit'] ?? 'pcs';

        return $data;
    }

    public function listCategories(int $organizationId, ?int $parentId = null): array
    {
        return ProductCategory::query()
            ->where('organization_id', $organizationId)
            ->where('parent_id', $parentId)
            ->where('is_active', true)
            ->with('children')
            ->orderBy('code')
            ->get()
            ->all();
    }

    public function createCategory(int $organizationId, array $data): ProductCategory
    {
        $data['organization_id'] = $organizationId;

        return ProductCategory::create($data);
    }

    public function updateCategory(ProductCategory $category, array $data): ProductCategory
    {
        $category->update($data);

        return $category->fresh(['parent', 'children']);
    }
}
