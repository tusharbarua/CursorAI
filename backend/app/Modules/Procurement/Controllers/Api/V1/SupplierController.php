<?php

namespace App\Modules\Procurement\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\SupplierResource;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Procurement\Requests\StoreSupplierRequest;
use App\Modules\Procurement\Requests\UpdateSupplierRequest;
use App\Modules\Procurement\Services\SupplierService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplierController extends ApiController
{
    public function __construct(
        protected SupplierService $suppliers
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->suppliers->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'status', 'sort']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($s) => new SupplierResource($s))
        );
    }

    public function store(StoreSupplierRequest $request): JsonResponse
    {
        $supplier = $this->suppliers->create(
            $request->user()->organization_id,
            $request->validated()
        );

        return $this->created(new SupplierResource($supplier));
    }

    public function show(Supplier $supplier): JsonResponse
    {
        return $this->success(new SupplierResource(
            $supplier->load('accountPayable')
        ));
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier): JsonResponse
    {
        $supplier = $this->suppliers->update($supplier, $request->validated());

        return $this->success(new SupplierResource($supplier));
    }

    public function destroy(Supplier $supplier): JsonResponse
    {
        $supplier->delete();

        return $this->success(null, 'Supplier deleted');
    }

    public function ledger(Request $request, Supplier $supplier): JsonResponse
    {
        return $this->success($this->suppliers->ledger(
            $supplier,
            $request->query('from'),
            $request->query('to')
        ));
    }

    public function aging(Supplier $supplier): JsonResponse
    {
        return $this->success($this->suppliers->aging($supplier));
    }

    public function transactions(Request $request, Supplier $supplier): JsonResponse
    {
        return $this->success($this->suppliers->transactions(
            $supplier,
            $request->query('from'),
            $request->query('to')
        ));
    }

    public function export(Request $request): JsonResponse
    {
        return $this->success($this->suppliers->export(
            $request->user()->organization_id,
            $request->only(['status'])
        ));
    }
}
