<?php

namespace App\Modules\Inventory\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\ProductResource;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Requests\UpdateProductRequest;
use App\Modules\Inventory\Services\ProductService;
use App\Support\ProductAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

    public function store(Request $request): JsonResponse
    {
        ProductAuthorization::denyUnlessCanManage($request);

        $validated = $request->validate([
            'category_id' => ['nullable', 'exists:product_categories,id'],
            'sku' => ['nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'unit' => ['nullable', 'string', 'max:20'],
            'pricing_method' => ['nullable', 'string', 'in:fixed_quantity,per_watt,per_meter'],
            'standard_cost' => ['nullable', 'numeric', 'min:0'],
            'selling_price' => ['nullable', 'numeric', 'min:0'],
            'vat_rate' => ['nullable', 'numeric', 'min:0'],
            'cable_category' => ['nullable', 'string', 'in:DC,AC'],
            'voltage_v' => ['nullable', 'numeric', 'min:0'],
            'cross_section_mm2' => ['nullable', 'string', 'max:10'],
            'ampere_rating_a' => ['nullable', 'numeric', 'min:0'],
            'cable_type' => ['nullable', 'string', 'max:100'],
            'manufacturer' => ['nullable', 'string', 'max:100'],
            'battery_type' => ['nullable', 'string', 'max:50'],
            'voltage_level_type' => ['nullable', 'string', 'max:50'],
            'stored_energy_kwh' => ['nullable', 'numeric', 'min:0'],
            'usable_energy_kwh' => ['nullable', 'numeric', 'min:0'],
            'max_charge_discharge_rate_c' => ['nullable', 'numeric', 'min:0'],
            'recommended_charge_discharge_rate_c' => ['nullable', 'numeric', 'min:0'],
            'max_charge_current_a' => ['nullable', 'numeric', 'min:0'],
            'max_discharge_current_a' => ['nullable', 'numeric', 'min:0'],
            'dod_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'unit_pack_size_kwh' => ['nullable', 'numeric', 'min:0'],
            'number_of_packs' => ['nullable', 'integer', 'min:0'],
            'eol' => ['nullable', 'string', 'max:255'],
            'life_cycle_cycles' => ['nullable', 'numeric', 'min:0'],
            'warranty' => ['nullable', 'string', 'max:255'],
            'model_number' => ['nullable', 'string', 'max:100'],
            'origin' => ['nullable', 'string', 'max:100'],
            'inverter_type' => ['nullable', 'string', 'in:Ongrid,Hybrid,Offgrid'],
            'hybrid_voltage_level' => ['nullable', 'string', 'required_if:inverter_type,Hybrid', 'in:hybrid-low-voltage,hybrid-high-voltage'],
            'capacity_kw' => ['nullable', 'numeric', 'min:0'],
            'mppt_count' => ['nullable', 'integer', 'min:0'],
            'strings_per_inverter' => ['nullable', 'integer', 'min:0'],
            'max_dc_input_current_per_mppt_a' => ['nullable', 'numeric', 'min:0'],
            'max_output_current_a' => ['nullable', 'numeric', 'min:0'],
            'max_input_voltage_v' => ['nullable', 'numeric', 'min:0'],
            'rated_input_voltage_v' => ['nullable', 'numeric', 'min:0'],
            'mppt_voltage_range' => ['nullable', 'string', 'max:100'],
            'output_voltage_v' => ['nullable', 'numeric', 'min:0'],
            'ip_rating' => ['nullable', 'string', 'max:50'],
            'communication' => ['nullable', 'string', 'max:255'],
            'battery_input_voltage_v' => ['nullable', 'numeric', 'min:0'],
            'backup_power_capacity_kw' => ['nullable', 'numeric', 'min:0'],
            'voc_v' => ['nullable', 'numeric', 'min:0'],
            'isc_a' => ['nullable', 'numeric', 'min:0'],
            'vmp_v' => ['nullable', 'numeric', 'min:0'],
            'imp_a' => ['nullable', 'numeric', 'min:0'],
            'dimension' => ['nullable', 'string', 'max:100'],
            'weight_kg' => ['nullable', 'numeric', 'min:0'],
            'number_of_cells' => ['nullable', 'integer', 'min:0'],
            'efficiency_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'track_serial' => ['nullable', 'boolean'],
            'track_batch' => ['nullable', 'boolean'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            'minimum_stock' => ['nullable', 'numeric', 'min:0'],
            'wattage' => ['nullable', 'numeric', 'min:0'],
            'capacity' => ['nullable', 'numeric', 'min:0'],
            'voltage' => ['nullable', 'numeric', 'min:0'],
            'current_rating' => ['nullable', 'numeric', 'min:0'],
            'warranty_months' => ['nullable', 'integer', 'min:0'],
            'barcode' => ['nullable', 'string', 'max:50'],
            'tax_category' => ['nullable', 'string', 'max:30'],
            'default_supplier_id' => ['nullable', 'exists:suppliers,id'],
            'inventory_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'is_active' => ['nullable', 'boolean'],
            'specifications' => ['nullable', 'array'],
        ]);

        $product = $this->products->create(
            $request->user()->organization_id,
            $validated
        );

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
        $product = $this->products->update($product, $request->validated());

        return $this->success(new ProductResource($product->load(['category', 'defaultSupplier', 'inventoryAccount'])));
    }

    public function destroy(Request $request, Product $product): JsonResponse
    {
        ProductAuthorization::denyUnlessCanManage($request);

        $result = $this->products->delete($product);

        return $this->success(
            $result,
            $result['archived']
                ? 'Product archived because it is referenced in documents.'
                : 'Product deleted'
        );
    }

    public function uploadImage(Request $request, Product $product): JsonResponse
    {
        ProductAuthorization::denyUnlessCanManage($request);
        $request->validate([
            'image' => ['required', 'file', 'image', 'max:5120'],
        ]);

        $path = $request->file('image')->store(
            'products/' . $product->organization_id,
            'public'
        );

        $product->update(['image_path' => $path]);

        return $this->success([
            'image_path' => $path,
            'url' => asset('storage/' . $path),
        ], 'Image uploaded');
    }
}
