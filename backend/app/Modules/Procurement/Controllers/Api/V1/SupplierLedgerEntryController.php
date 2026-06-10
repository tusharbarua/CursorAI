<?php

namespace App\Modules\Procurement\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\SupplierLedgerEntryResource;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Procurement\Models\SupplierLedgerEntry;
use App\Modules\Procurement\Requests\StoreSupplierLedgerEntryRequest;
use App\Modules\Procurement\Requests\UpdateSupplierLedgerEntryRequest;
use App\Modules\Procurement\Services\SupplierLedgerEntryService;
use Illuminate\Http\JsonResponse;

class SupplierLedgerEntryController extends ApiController
{
    public function __construct(
        protected SupplierLedgerEntryService $ledgerEntries
    ) {}

    public function store(StoreSupplierLedgerEntryRequest $request, Supplier $supplier): JsonResponse
    {
        $entry = $this->ledgerEntries->create(
            $supplier,
            $request->user()->organization_id,
            $request->user()->id,
            $request->validated()
        );

        return $this->created(new SupplierLedgerEntryResource($entry));
    }

    public function update(
        UpdateSupplierLedgerEntryRequest $request,
        Supplier $supplier,
        SupplierLedgerEntry $ledgerEntry
    ): JsonResponse {
        $this->assertEntryBelongsToSupplier($supplier, $ledgerEntry);

        $entry = $this->ledgerEntries->update(
            $ledgerEntry,
            $request->user()->id,
            $request->validated()
        );

        return $this->success(new SupplierLedgerEntryResource($entry));
    }

    public function destroy(Supplier $supplier, SupplierLedgerEntry $ledgerEntry): JsonResponse
    {
        $this->assertEntryBelongsToSupplier($supplier, $ledgerEntry);

        $this->ledgerEntries->delete($ledgerEntry);

        return $this->success(null, 'Ledger entry deleted');
    }

    protected function assertEntryBelongsToSupplier(Supplier $supplier, SupplierLedgerEntry $entry): void
    {
        abort_if(
            $entry->supplier_id !== $supplier->id,
            404,
            'Supplier ledger entry not found.'
        );
    }
}
