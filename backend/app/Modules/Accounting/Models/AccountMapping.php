<?php

namespace App\Modules\Accounting\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountMapping extends Model
{
    use BelongsToOrganization;

    public const KEY_ACCOUNTS_RECEIVABLE = 'accounts_receivable';

    public const KEY_ACCOUNTS_PAYABLE = 'accounts_payable';

    public const KEY_SALES_REVENUE = 'sales_revenue';

    public const KEY_SERVICE_REVENUE = 'service_revenue';

    public const KEY_INVENTORY = 'inventory';

    public const KEY_COGS = 'cogs';

    public const KEY_SALES_RETURNS = 'sales_returns';

    public const KEY_OUTPUT_VAT = 'output_vat';

    public const KEY_INPUT_VAT = 'input_vat';

    public const KEY_CUSTOMER_ADVANCES = 'customer_advances';

    public const KEY_SUPPLIER_ADVANCES = 'supplier_advances';

    public const KEY_BANK_CHARGES = 'bank_charges';

    public const KEY_BAD_DEBT = 'bad_debt';

    public const KEY_ROUNDING = 'rounding';

    public const KEY_RETAINED_EARNINGS = 'retained_earnings';

    public const KEY_OPENING_BALANCE_EQUITY = 'opening_balance_equity';

    public const KEY_SUSPENSE = 'suspense';

    public const KEY_DEFAULT_BANK = 'default_bank';

    public const KEY_DEFAULT_CASH = 'default_cash';

    public const KEY_OPERATING_EXPENSES = 'operating_expenses';

    public const KEY_PURCHASE_PRICE_VARIANCE = 'purchase_price_variance';

    public const KEY_GOODS_RECEIVED_NOT_INVOICED = 'goods_received_not_invoiced';

    /** @return list<string> */
    public static function requiredKeys(): array
    {
        return [
            self::KEY_ACCOUNTS_RECEIVABLE,
            self::KEY_ACCOUNTS_PAYABLE,
            self::KEY_SALES_REVENUE,
            self::KEY_INVENTORY,
            self::KEY_COGS,
            self::KEY_GOODS_RECEIVED_NOT_INVOICED,
            self::KEY_OUTPUT_VAT,
            self::KEY_INPUT_VAT,
            self::KEY_CUSTOMER_ADVANCES,
            self::KEY_SUPPLIER_ADVANCES,
            self::KEY_DEFAULT_BANK,
            self::KEY_DEFAULT_CASH,
            self::KEY_OPERATING_EXPENSES,
        ];
    }

    protected $table = 'accounting_account_mappings';

    protected $fillable = [
        'organization_id',
        'mapping_key',
        'chart_of_account_id',
        'is_required',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'chart_of_account_id');
    }
}
