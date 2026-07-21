<?php

namespace App\Modules\Inventory\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\ProductResource;
use App\Modules\Inventory\Exceptions\DeletedProductSkuConflictException;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Requests\StoreProductRequest;
use App\Modules\Inventory\Requests\UpdateProductRequest;
use App\Modules\Inventory\Services\ProductService;
use App\Support\ProductAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ProductController extends ApiController
{
    public function __construct(
        protected ProductService $products
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->products->paginate(
            $request->user()->organization_id,
            $request->only([
                'search',
                'category_id',
                'is_active',
                'trashed',
                'sort',
                'cable_category',
                'voltage_v',
                'cross_section_mm2',
                'manufacturer',
                'cable_type',
                'battery_type',
                'voltage_level_type',
                'stored_energy_kwh',
                'origin',
                'model_number',
                'inverter_type',
                'brand',
                'model',
                'capacity_kw',
                'wattage',
                'efficiency_percent',
            ]),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($p) => new ProductResource($p))
        );
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        try {
            $product = $this->products->create(
                $request->user()->organization_id,
                $request->validated()
            );
        } catch (DeletedProductSkuConflictException $e) {
            return $this->deletedSkuConflict($e);
        }

        return $this->created(new ProductResource($product->load(['category', 'defaultSupplier'])));
    }

    public function show(Product $product): JsonResponse
    {
        return $this->success(new ProductResource(
            $product->load(['category', 'defaultSupplier', 'inventoryAccount'])
        ));
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        try {
            $product = $this->products->update($product, $request->validated());
        } catch (DeletedProductSkuConflictException $e) {
            return $this->deletedSkuConflict($e);
        }

        return $this->success(new ProductResource($product->load(['category', 'defaultSupplier', 'inventoryAccount'])));
    }

    public function destroy(Request $request, Product $product): JsonResponse
    {
        ProductAuthorization::denyUnlessCanManage($request);

        $result = $this->products->delete($product);

        return $this->success(
            $result,
            $result['referenced']
                ? 'Product archived because it is referenced in documents.'
                : 'Product archived'
        );
    }

    public function restore(Request $request, int $product): JsonResponse
    {
        ProductAuthorization::denyUnlessCanManage($request);

        $model = Product::onlyTrashed()
            ->where('organization_id', $request->user()->organization_id)
            ->where('id', $product)
            ->firstOrFail();

        try {
            $restored = $this->products->restore($model);
        } catch (DeletedProductSkuConflictException $e) {
            return $this->deletedSkuConflict($e);
        } catch (ValidationException $e) {
            throw $e;
        }

        return $this->success(
            new ProductResource($restored->load(['category', 'defaultSupplier', 'inventoryAccount'])),
            'Product restored'
        );
    }

    public function uploadImage(Request $request, Product $product): JsonResponse
    {
        ProductAuthorization::denyUnlessCanManage($request);
        $request->validate([
            'image' => ['required', 'file', 'image', 'max:5120'],
        ]);

        $path = $request->file('image')->store(
            'products/'.$product->organization_id,
            'public'
        );

        $product->update(['image_path' => $path]);

        return $this->success([
            'image_path' => $path,
            'url' => asset('storage/'.$path),
        ], 'Image uploaded');
    }

    protected function deletedSkuConflict(DeletedProductSkuConflictException $e): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $e->getMessage(),
            'code' => 'DELETED_PRODUCT_EXISTS',
            'deleted_product' => $e->payload(),
            'actions' => ['restore', 'change_sku'],
            'errors' => [
                'sku' => [$e->getMessage()],
            ],
        ], 409);
    }
}
