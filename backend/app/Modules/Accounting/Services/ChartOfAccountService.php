<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\ChartOfAccount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class ChartOfAccountService
{
    public function tree(int $organizationId): Collection
    {
        return Cache::remember(
            "coa:tree:{$organizationId}",
            config('security.coa_cache_ttl', 3600),
            function () use ($organizationId) {
                $accounts = ChartOfAccount::query()
                    ->where('organization_id', $organizationId)
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('code')
                    ->get();

                return $this->buildTree($accounts);
            }
        );
    }

    public static function flushCache(int $organizationId): void
    {
        Cache::forget("coa:tree:{$organizationId}");
    }

    public function flatList(int $organizationId, bool $postableOnly = true): Collection
    {
        $query = ChartOfAccount::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->orderBy('code');

        if ($postableOnly) {
            $query->where('is_group', false);
        }

        return $query->get();
    }

    protected function buildTree(Collection $accounts, ?int $parentId = null): Collection
    {
        return $accounts
            ->where('parent_id', $parentId)
            ->map(fn (ChartOfAccount $account) => [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'root_type' => $account->root_type,
                'account_type' => $account->account_type,
                'is_group' => $account->is_group,
                'is_system' => $account->is_system,
                'opening_balance' => (float) $account->opening_balance,
                'current_balance' => (float) $account->current_balance,
                'children' => $this->buildTree($accounts, $account->id),
            ])
            ->values();
    }

    public function seedDefaultCoa(int $organizationId): void
    {
        $roots = [
            ['code' => '1000', 'name' => 'Assets', 'root_type' => 'asset', 'account_type' => 'other', 'is_group' => true, 'sort_order' => 1],
            ['code' => '2000', 'name' => 'Liabilities', 'root_type' => 'liability', 'account_type' => 'other', 'is_group' => true, 'sort_order' => 2],
            ['code' => '3000', 'name' => 'Equity', 'root_type' => 'equity', 'account_type' => 'other', 'is_group' => true, 'sort_order' => 3],
            ['code' => '4000', 'name' => 'Income', 'root_type' => 'income', 'account_type' => 'other', 'is_group' => true, 'sort_order' => 4],
            ['code' => '5000', 'name' => 'Expenses', 'root_type' => 'expense', 'account_type' => 'other', 'is_group' => true, 'sort_order' => 5],
        ];

        foreach ($roots as $root) {
            ChartOfAccount::firstOrCreate(
                ['organization_id' => $organizationId, 'code' => $root['code']],
                array_merge($root, ['is_system' => true, 'is_active' => true, 'currency' => 'BDT'])
            );
        }

        $children = [
            ['code' => '1100', 'name' => 'Cash & Bank', 'root_type' => 'asset', 'account_type' => 'bank', 'parent_code' => '1000'],
            ['code' => '1110', 'name' => 'Petty Cash', 'root_type' => 'asset', 'account_type' => 'cash', 'parent_code' => '1000'],
            ['code' => '1200', 'name' => 'Accounts Receivable', 'root_type' => 'asset', 'account_type' => 'receivable', 'parent_code' => '1000'],
            ['code' => '2160', 'name' => 'Supplier Advance Asset', 'root_type' => 'asset', 'account_type' => 'other', 'parent_code' => '1200'],
            ['code' => '1300', 'name' => 'Inventory — Solar Materials', 'root_type' => 'asset', 'account_type' => 'inventory', 'parent_code' => '1000'],
            ['code' => '1400', 'name' => 'VAT Input (Recoverable)', 'root_type' => 'asset', 'account_type' => 'vat_input', 'parent_code' => '1000'],
            ['code' => '2100', 'name' => 'Accounts Payable', 'root_type' => 'liability', 'account_type' => 'payable', 'parent_code' => '2000'],
            ['code' => '2125', 'name' => 'Goods Received Not Invoiced', 'root_type' => 'liability', 'account_type' => 'other', 'parent_code' => '2000'],
            ['code' => '2150', 'name' => 'Customer Advance Liability', 'root_type' => 'liability', 'account_type' => 'other', 'parent_code' => '2000'],
            ['code' => '2200', 'name' => 'VAT Payable (Output)', 'root_type' => 'liability', 'account_type' => 'vat_output', 'parent_code' => '2000'],
            ['code' => '3100', 'name' => 'Retained Earnings', 'root_type' => 'equity', 'account_type' => 'other', 'parent_code' => '3000'],
            ['code' => '4100', 'name' => 'Solar Installation Revenue', 'root_type' => 'income', 'account_type' => 'other', 'parent_code' => '4000'],
            ['code' => '4200', 'name' => 'AMC / Service Revenue', 'root_type' => 'income', 'account_type' => 'other', 'parent_code' => '4000'],
            ['code' => '5100', 'name' => 'Cost of Goods Sold', 'root_type' => 'expense', 'account_type' => 'cogs', 'parent_code' => '5000'],
            ['code' => '5195', 'name' => 'Purchase Price Variance', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000'],
            ['code' => '5200', 'name' => 'Operating Expenses', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000'],
            ['code' => '5300', 'name' => 'Project Labor Cost', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000'],
        ];

        foreach ($children as $child) {
            $parent = ChartOfAccount::where('organization_id', $organizationId)
                ->where('code', $child['parent_code'])
                ->first();

            ChartOfAccount::firstOrCreate(
                ['organization_id' => $organizationId, 'code' => $child['code']],
                [
                    'name' => $child['name'],
                    'root_type' => $child['root_type'],
                    'account_type' => $child['account_type'],
                    'parent_id' => $parent?->id,
                    'is_group' => false,
                    'is_system' => true,
                    'is_active' => true,
                    'currency' => 'BDT',
                ]
            );
        }
    }
}
