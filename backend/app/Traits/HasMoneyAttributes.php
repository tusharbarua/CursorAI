<?php

namespace App\Traits;

trait HasMoneyAttributes
{
    protected function moneyCasts(): array
    {
        return [
            'subtotal' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'vat_amount' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'total_amount' => 'decimal:4',
            'amount' => 'decimal:4',
            'unit_price' => 'decimal:4',
            'line_total' => 'decimal:4',
            'balance' => 'decimal:4',
            'debit' => 'decimal:4',
            'credit' => 'decimal:4',
            'opening_balance' => 'decimal:4',
            'closing_balance' => 'decimal:4',
        ];
    }
}
