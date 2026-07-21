<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Procurement\Models\VendorBill;

/**
 * @deprecated Prefer VendorBillLineAllocationService — kept as a thin facade for existing callers.
 */
class PurchasePriceVarianceService
{
    public function __construct(
        protected VendorBillLineAllocationService $allocation
    ) {}

    /**
     * @return array{requires_ppv: bool, grni_clear_amount: float|null, bill_subtotal: float, variance: float, expense_amount?: float, taxable_amount?: float}
     */
    public function resolveForBill(VendorBill $bill): array
    {
        return $this->allocation->resolveForBill($bill);
    }

    public function markLinesBilled(VendorBill $bill): void
    {
        $this->allocation->markLinesBilled($bill);
    }
}
