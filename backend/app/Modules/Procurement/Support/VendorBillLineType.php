<?php

namespace App\Modules\Procurement\Support;

/**
 * Explicit supplier-bill line classification for perpetual-inventory posting.
 */
final class VendorBillLineType
{
    /** Inventory line linked to a specific GRN item (clears GRNI). */
    public const GRN_INVENTORY = 'grn_inventory';

    /** Non-stock operating expense (no inventory GL). */
    public const DIRECT_EXPENSE = 'direct_expense';

    /** Fixed-asset acquisition line (posts to operating/asset expense mapping until FA automation). */
    public const FIXED_ASSET = 'fixed_asset';

    /** Non-stock service line. */
    public const SERVICE = 'service';

    /**
     * Inventory product without a GRN item — not permitted for Inventory debit on bill.
     * Kept as a sentinel for validation errors only.
     */
    public const INVENTORY_WITHOUT_GRN = 'inventory_without_grn';

    /** @return list<string> */
    public static function allowedExplicit(): array
    {
        return [
            self::GRN_INVENTORY,
            self::DIRECT_EXPENSE,
            self::FIXED_ASSET,
            self::SERVICE,
        ];
    }
}
