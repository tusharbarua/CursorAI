<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Procurement\Models\GrnItem;
use App\Modules\Procurement\Models\PurchaseOrderLine;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Models\QuotationLine;
use App\Support\BatteryProductSpecs;
use App\Support\CableProductSpecs;
use App\Support\PerMeterProductPricing;
use App\Support\ProductPricingMethod;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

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

        $count = Product::withTrashed()
            ->where('organization_id', $organizationId)
            ->count() + 1;

        return $prefix . '-' . str_pad((string) $count, 5, '0', STR_PAD_LEFT);
    }

    public function create(int $organizationId, array $data): Product
    {
        return DB::transaction(function () use ($organizationId, $data) {
            if (empty($data['sku'])) {
                $data['sku'] = $this->generateSku($organizationId, $data['category_id'] ?? null);
            }

            $data['organization_id'] = $organizationId;
            $data = $this->applyCategoryDefaults($data);

            return Product::create($data);
        });
    }

    public function update(Product $product, array $data): Product
    {
        $data = $this->applyCategoryDefaults(array_merge(
            ['category_id' => $data['category_id'] ?? $product->category_id],
            $data
        ));

        $product->update($data);

        return $product->fresh(['category', 'defaultSupplier', 'inventoryAccount']);
    }

    /**
     * @return array{archived: bool, referenced: bool}
     */
    public function delete(Product $product): array
    {
        $referenced = $this->isReferenced($product);

        if ($referenced) {
            $product->update(['is_active' => false]);
        }

        $product->delete();

        return [
            'archived' => $referenced,
            'referenced' => $referenced,
        ];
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
                    ->orWhere('specifications->voltage_level_type', 'ilike', "%{$search}%");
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
