<?php

namespace App\Modules\Sales\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\CustomerResource;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Requests\StoreCustomerRequest;
use App\Modules\Sales\Requests\UpdateCustomerRequest;
use App\Modules\Sales\Services\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends ApiController
{
    public function __construct(
        protected CustomerService $customers
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->customers->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'status', 'customer_type', 'sort']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($c) => new CustomerResource($c))
        );
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $customer = $this->customers->create(
            $request->user()->organization_id,
            $request->validated()
        );

        return $this->created(new CustomerResource($customer->load('assignedSalesEngineer')));
    }

    public function show(Customer $customer): JsonResponse
    {
        return $this->success(new CustomerResource(
            $customer->loadCount('quotations')
                ->load(['assignedSalesEngineer', 'accountReceivable', 'leads', 'projects'])
        ));
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): JsonResponse
    {
        $customer = $this->customers->update($customer, $request->validated());

        return $this->success(new CustomerResource($customer));
    }

    public function destroy(Request $request, Customer $customer): JsonResponse
    {
        if (! $request->user()->can('sales.customers.delete')) {
            abort(403, 'You are not allowed to delete customers.');
        }

        $result = $this->customers->delete($customer);

        return $this->success($result, 'Customer deleted');
    }

    public function ledger(Request $request, Customer $customer): JsonResponse
    {
        return $this->success($this->customers->ledger(
            $customer,
            $request->query('from'),
            $request->query('to')
        ));
    }

    public function aging(Customer $customer): JsonResponse
    {
        return $this->success($this->customers->aging($customer));
    }

    public function billingSummary(Customer $customer): JsonResponse
    {
        $overview = app(\App\Modules\Sales\Services\QuotationBillingService::class)
            ->customerBillingOverview((int) $customer->organization_id, (int) $customer->id);

        return $this->success($overview);
    }

    public function transactions(Request $request, Customer $customer): JsonResponse
    {
        return $this->success($this->customers->transactions(
            $customer,
            $request->query('from'),
            $request->query('to')
        ));
    }

    public function export(Request $request): JsonResponse
    {
        return $this->success($this->customers->export(
            $request->user()->organization_id,
            $request->only(['status'])
        ));
    }
}
