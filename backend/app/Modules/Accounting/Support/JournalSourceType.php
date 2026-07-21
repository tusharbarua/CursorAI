<?php

namespace App\Modules\Accounting\Support;

/**
 * Canonical journal source_type / posting-rule identifiers.
 */
final class JournalSourceType
{
    public const VENDOR_BILL = 'vendor_bill';

    public const GOODS_RECEIPT = 'goods_receipt';

    public const PURCHASE_RETURN = 'purchase_return';

    public const GRNI_RETURN = 'grni_return';

    public const SALES_INVOICE = 'sales_invoice';

    public const CUSTOMER_RECEIPT = 'customer_receipt';

    public const SUPPLIER_PAYMENT = 'supplier_payment';

    public const COGS = 'cogs';

    public const COGS_REVERSAL = 'cogs_reversal';

    public const BANK_TRANSFER = 'bank_transfer';

    public const MANUAL_JOURNAL = 'manual_journal';

    public const PROJECT_EXPENSE = 'project_expense';
}
