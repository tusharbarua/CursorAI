<?php

namespace App\Support;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Services\ChartOfAccountService;
use App\Modules\Core\Models\Organization;

/**
 * Idempotent Chart of Accounts master data based on the historical seedDefaultCoa
 * structure, expanded with the ERP's required solar-EPC baseline accounts.
 *
 * Existing account codes and balances are never deleted or re-parented destructively.
 */
class ChartOfAccountsMaster
{
    /**
     * @return array{organizations: int, created: int, skipped: int}
     */
    public static function ensureForAllOrganizations(): array
    {
        $totals = ['organizations' => 0, 'created' => 0, 'skipped' => 0];

        Organization::query()->orderBy('id')->each(function (Organization $organization) use (&$totals) {
            $totals['organizations']++;
            $stats = self::ensureForOrganization((int) $organization->id);
            $totals['created'] += $stats['created'];
            $totals['skipped'] += $stats['skipped'];
        });

        return $totals;
    }

    /**
     * @return array{created: int, skipped: int}
     */
    public static function ensureForOrganization(int $organizationId): array
    {
        $before = ChartOfAccount::query()->where('organization_id', $organizationId)->count();

        // Preserve the original historical seeder first (codes 1000–5300).
        (new ChartOfAccountService)->seedDefaultCoa($organizationId);

        foreach (self::additionalAccounts() as $account) {
            $parentId = null;
            if (! empty($account['parent_code'])) {
                $parentId = ChartOfAccount::query()
                    ->where('organization_id', $organizationId)
                    ->where('code', $account['parent_code'])
                    ->value('id');
            }

            ChartOfAccount::firstOrCreate(
                [
                    'organization_id' => $organizationId,
                    'code' => $account['code'],
                ],
                [
                    'name' => $account['name'],
                    'root_type' => $account['root_type'],
                    'account_type' => $account['account_type'],
                    'parent_id' => $parentId,
                    'is_group' => (bool) ($account['is_group'] ?? false),
                    'is_system' => true,
                    'is_active' => true,
                    'currency' => 'BDT',
                    'sort_order' => (int) ($account['sort_order'] ?? 0),
                ]
            );
        }

        ChartOfAccountService::flushCache($organizationId);

        $after = ChartOfAccount::query()->where('organization_id', $organizationId)->count();

        return [
            'created' => max(0, $after - $before),
            'skipped' => max(0, $before),
        ];
    }

    /**
     * Additional accounts beyond the original seedDefaultCoa set.
     * Uses unused codes so historical mappings (1100/1200/2100/4100/…) stay intact.
     *
     * @return list<array<string, mixed>>
     */
    public static function additionalAccounts(): array
    {
        return [
            // Asset details
            ['code' => '1120', 'name' => 'Cash in Hand', 'root_type' => 'asset', 'account_type' => 'cash', 'parent_code' => '1000', 'sort_order' => 12],
            ['code' => '1210', 'name' => 'Employee Advances', 'root_type' => 'asset', 'account_type' => 'other', 'parent_code' => '1000', 'sort_order' => 22],
            ['code' => '1500', 'name' => 'Security Deposits', 'root_type' => 'asset', 'account_type' => 'other', 'parent_code' => '1000', 'sort_order' => 50],
            ['code' => '1600', 'name' => 'Prepaid Expenses', 'root_type' => 'asset', 'account_type' => 'other', 'parent_code' => '1000', 'sort_order' => 60],
            ['code' => '1700', 'name' => 'Tools and Equipment', 'root_type' => 'asset', 'account_type' => 'fixed_asset', 'parent_code' => '1000', 'sort_order' => 70],
            ['code' => '1710', 'name' => 'Office Equipment', 'root_type' => 'asset', 'account_type' => 'fixed_asset', 'parent_code' => '1000', 'sort_order' => 71],
            ['code' => '1720', 'name' => 'Furniture and Fixtures', 'root_type' => 'asset', 'account_type' => 'fixed_asset', 'parent_code' => '1000', 'sort_order' => 72],
            ['code' => '1730', 'name' => 'Vehicles', 'root_type' => 'asset', 'account_type' => 'fixed_asset', 'parent_code' => '1000', 'sort_order' => 73],
            ['code' => '1790', 'name' => 'Accumulated Depreciation', 'root_type' => 'asset', 'account_type' => 'other', 'parent_code' => '1000', 'sort_order' => 79],
            ['code' => '1800', 'name' => 'Other Current Assets', 'root_type' => 'asset', 'account_type' => 'other', 'parent_code' => '1000', 'sort_order' => 80],
            ['code' => '1900', 'name' => 'Other Non-Current Assets', 'root_type' => 'asset', 'account_type' => 'other', 'parent_code' => '1000', 'sort_order' => 90],

            // Liability details
            ['code' => '2210', 'name' => 'Tax Deducted at Source Payable', 'root_type' => 'liability', 'account_type' => 'other', 'parent_code' => '2000', 'sort_order' => 21],
            ['code' => '2300', 'name' => 'Salaries Payable', 'root_type' => 'liability', 'account_type' => 'other', 'parent_code' => '2000', 'sort_order' => 30],
            ['code' => '2400', 'name' => 'Accrued Expenses', 'root_type' => 'liability', 'account_type' => 'other', 'parent_code' => '2000', 'sort_order' => 40],
            ['code' => '2500', 'name' => 'Short-Term Loans', 'root_type' => 'liability', 'account_type' => 'other', 'parent_code' => '2000', 'sort_order' => 50],
            ['code' => '2600', 'name' => 'Long-Term Loans', 'root_type' => 'liability', 'account_type' => 'other', 'parent_code' => '2000', 'sort_order' => 60],
            ['code' => '2700', 'name' => 'Other Current Liabilities', 'root_type' => 'liability', 'account_type' => 'other', 'parent_code' => '2000', 'sort_order' => 70],
            ['code' => '2800', 'name' => 'Other Non-Current Liabilities', 'root_type' => 'liability', 'account_type' => 'other', 'parent_code' => '2000', 'sort_order' => 80],

            // Equity details
            ['code' => '3200', 'name' => "Owner's Capital", 'root_type' => 'equity', 'account_type' => 'other', 'parent_code' => '3000', 'sort_order' => 20],
            ['code' => '3300', 'name' => "Owner's Drawings", 'root_type' => 'equity', 'account_type' => 'other', 'parent_code' => '3000', 'sort_order' => 30],
            ['code' => '3400', 'name' => 'Current Year Earnings', 'root_type' => 'equity', 'account_type' => 'other', 'parent_code' => '3000', 'sort_order' => 40],

            // Revenue details
            ['code' => '4110', 'name' => 'Solar EPC Revenue', 'root_type' => 'income', 'account_type' => 'other', 'parent_code' => '4000', 'sort_order' => 11],
            ['code' => '4300', 'name' => 'Product Sales Revenue', 'root_type' => 'income', 'account_type' => 'other', 'parent_code' => '4000', 'sort_order' => 30],
            ['code' => '4400', 'name' => 'Installation Revenue', 'root_type' => 'income', 'account_type' => 'other', 'parent_code' => '4000', 'sort_order' => 40],
            ['code' => '4500', 'name' => 'Engineering and Consultancy Revenue', 'root_type' => 'income', 'account_type' => 'other', 'parent_code' => '4000', 'sort_order' => 50],
            ['code' => '4600', 'name' => 'Service Revenue', 'root_type' => 'income', 'account_type' => 'other', 'parent_code' => '4000', 'sort_order' => 60],
            ['code' => '4700', 'name' => 'Maintenance Revenue', 'root_type' => 'income', 'account_type' => 'other', 'parent_code' => '4000', 'sort_order' => 70],
            ['code' => '4800', 'name' => 'Other Operating Revenue', 'root_type' => 'income', 'account_type' => 'other', 'parent_code' => '4000', 'sort_order' => 80],
            ['code' => '4900', 'name' => 'Other Income', 'root_type' => 'income', 'account_type' => 'other', 'parent_code' => '4000', 'sort_order' => 90],

            // COGS / direct costs
            ['code' => '5110', 'name' => 'Material Cost', 'root_type' => 'expense', 'account_type' => 'cogs', 'parent_code' => '5000', 'sort_order' => 11],
            ['code' => '5120', 'name' => 'Solar Module Cost', 'root_type' => 'expense', 'account_type' => 'cogs', 'parent_code' => '5000', 'sort_order' => 12],
            ['code' => '5130', 'name' => 'Inverter Cost', 'root_type' => 'expense', 'account_type' => 'cogs', 'parent_code' => '5000', 'sort_order' => 13],
            ['code' => '5140', 'name' => 'Battery / ESS Cost', 'root_type' => 'expense', 'account_type' => 'cogs', 'parent_code' => '5000', 'sort_order' => 14],
            ['code' => '5150', 'name' => 'Mounting Structure Cost', 'root_type' => 'expense', 'account_type' => 'cogs', 'parent_code' => '5000', 'sort_order' => 15],
            ['code' => '5160', 'name' => 'Cable and BOS Cost', 'root_type' => 'expense', 'account_type' => 'cogs', 'parent_code' => '5000', 'sort_order' => 16],
            ['code' => '5170', 'name' => 'Direct Labour', 'root_type' => 'expense', 'account_type' => 'cogs', 'parent_code' => '5000', 'sort_order' => 17],
            ['code' => '5180', 'name' => 'Installation Cost', 'root_type' => 'expense', 'account_type' => 'cogs', 'parent_code' => '5000', 'sort_order' => 18],
            ['code' => '5190', 'name' => 'Transportation and Delivery Cost', 'root_type' => 'expense', 'account_type' => 'cogs', 'parent_code' => '5000', 'sort_order' => 19],
            ['code' => '5195', 'name' => 'Subcontractor Cost', 'root_type' => 'expense', 'account_type' => 'cogs', 'parent_code' => '5000', 'sort_order' => 20],
            ['code' => '5198', 'name' => 'Project Direct Expenses', 'root_type' => 'expense', 'account_type' => 'cogs', 'parent_code' => '5000', 'sort_order' => 21],

            // Operating expenses under 5200 group conceptually (postable siblings under Expenses root)
            ['code' => '5210', 'name' => 'Salaries and Wages', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 30],
            ['code' => '5220', 'name' => 'Office Rent', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 31],
            ['code' => '5230', 'name' => 'Utilities', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 32],
            ['code' => '5240', 'name' => 'Internet and Communication', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 33],
            ['code' => '5250', 'name' => 'Travel and Conveyance', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 34],
            ['code' => '5260', 'name' => 'Vehicle Expense', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 35],
            ['code' => '5270', 'name' => 'Fuel Expense', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 36],
            ['code' => '5280', 'name' => 'Marketing and Advertising', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 37],
            ['code' => '5290', 'name' => 'Printing and Stationery', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 38],
            ['code' => '5310', 'name' => 'Software and Subscription', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 40],
            ['code' => '5320', 'name' => 'Professional Fees', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 41],
            ['code' => '5330', 'name' => 'Bank Charges', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 42],
            ['code' => '5340', 'name' => 'Insurance', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 43],
            ['code' => '5350', 'name' => 'Repairs and Maintenance', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 44],
            ['code' => '5360', 'name' => 'Training', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 45],
            ['code' => '5370', 'name' => 'Depreciation Expense', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 46],
            ['code' => '5380', 'name' => 'Bad Debt Expense', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 47],
            ['code' => '5390', 'name' => 'Miscellaneous Expense', 'root_type' => 'expense', 'account_type' => 'other', 'parent_code' => '5000', 'sort_order' => 48],
        ];
    }
}
