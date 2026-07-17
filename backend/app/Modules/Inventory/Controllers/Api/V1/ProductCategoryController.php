<?php

namespace App\Modules\Inventory\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\ProductCategoryResource;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCategoryController extends ApiController
{
    public function __construct(
        protected ProductService $products
    ) {}

    public function index(Request $request): JsonResponse
    {
        $categories = ProductCategory::query()
            ->where('organization_id', $request->user()->organization_id)
            ->when($request->query('parent_id'), fn ($q, $pid) => $q->where('parent_id', $pid))
            ->when($request->query('search'), function ($q, $search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('name', 'ilike', "%{$search}%")
                        ->orWhere('code', 'ilike', "%{$search}%");
                });
            })
            ->with(['parent', 'children'])
            ->orderBy('sort_order')
            ->orderBy('code')
            ->paginate($request->integer('per_page', 50));

        return $this->paginated(
            $categories->through(fn ($c) => new ProductCategoryResource($c))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'parent_id' => ['nullable', 'exists:product_categories,id'],
            'code' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:255'],
            'solar_category' => ['nullable', 'in:panel,inverter,battery,structure,cable,connector,meter,accessory,service,other'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $category = $this->products->createCategory(
            $request->user()->organization_id,
            $validated
        );

        return $this->created(new ProductCategoryResource($category));
    }

    public function show(ProductCategory $productCategory): JsonResponse
    {
        return $this->success(new ProductCategoryResource(
            $productCategory->load(['parent', 'children'])
        ));
    }

    public function update(Request $request, ProductCategory $productCategory): JsonResponse
    {
        $validated = $request->validate([
            'parent_id' => ['nullable', 'exists:product_categories,id'],
            'code' => ['sometimes', 'string', 'max:20'],
            'name' => ['sometimes', 'string', 'max:255'],
            'solar_category' => ['nullable', 'in:panel,inverter,battery,structure,cable,connector,meter,accessory,service,other'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        // Protect stable master codes from being renamed away from their system key.
        if ($productCategory->is_system && array_key_exists('code', $validated)) {
            unset($validated['code']);
        }

        $category = $this->products->updateCategory($productCategory, $validated);

        return $this->success(new ProductCategoryResource($category));
    }

    public function destroy(ProductCategory $productCategory): JsonResponse
    {
        if ($productCategory->is_system) {
            $productCategory->update(['is_active' => false]);

            return $this->success(
                new ProductCategoryResource($productCategory->fresh()),
                'System category deactivated (protected master data cannot be deleted)'
            );
        }

        $productCategory->delete();

        return $this->success(null, 'Category deleted');
    }
}
