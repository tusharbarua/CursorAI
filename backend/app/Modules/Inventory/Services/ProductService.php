<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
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

            return Product::create($data);
        });
    }

    public function update(Product $product, array $data): Product
    {
        $product->update($data);

        return $product->fresh(['category', 'defaultSupplier', 'inventoryAccount']);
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
                    ->orWhere('brand', 'ilike', "%{$search}%");
            });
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
