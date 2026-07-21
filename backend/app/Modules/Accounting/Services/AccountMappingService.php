<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\TaxCode;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class AccountMappingService
{
    /** @var array<string, string> mapping_key => preferred CoA code */
    public const DEFAULT_CODE_MAP = [
        AccountMapping::KEY_ACCOUNTS_RECEIVABLE => '1200',
        AccountMapping::KEY_ACCOUNTS_PAYABLE => '2100',
        AccountMapping::KEY_SALES_REVENUE => '4100',
        AccountMapping::KEY_SERVICE_REVENUE => '4200',
        AccountMapping::KEY_INVENTORY => '1300',
        AccountMapping::KEY_COGS => '5100',
        AccountMapping::KEY_SALES_RETURNS => '4100',
        AccountMapping::KEY_OUTPUT_VAT => '2200',
        AccountMapping::KEY_INPUT_VAT => '1400',
        AccountMapping::KEY_CUSTOMER_ADVANCES => '2150',
        AccountMapping::KEY_SUPPLIER_ADVANCES => '2160',
        AccountMapping::KEY_DEFAULT_BANK => '1100',
        AccountMapping::KEY_DEFAULT_CASH => '1110',
        AccountMapping::KEY_OPERATING_EXPENSES => '5200',
        AccountMapping::KEY_BAD_DEBT => '5200',
        AccountMapping::KEY_BANK_CHARGES => '5200',
        AccountMapping::KEY_ROUNDING => '5200',
        AccountMapping::KEY_RETAINED_EARNINGS => '3100',
        AccountMapping::KEY_OPENING_BALANCE_EQUITY => '3100',
        AccountMapping::KEY_PURCHASE_PRICE_VARIANCE => '5195',
        AccountMapping::KEY_GOODS_RECEIVED_NOT_INVOICED => '2125',
        // Intentionally omitted from defaults — never create a silent suspense mapping.
    ];

    public function ensureDefaults(int $organizationId): void
    {
        DB::transaction(function () use ($organizationId) {
            foreach (self::DEFAULT_CODE_MAP as $key => $code) {
                $account = ChartOfAccount::query()
                    ->where('organization_id', $organizationId)
                    ->where('code', $code)
                    ->first();

                if (! $account) {
                    continue;
                }

                AccountMapping::query()->firstOrCreate(
                    [
                        'organization_id' => $organizationId,
                        'mapping_key' => $key,
                    ],
                    [
                        'chart_of_account_id' => $account->id,
                        'is_required' => in_array($key, AccountMapping::requiredKeys(), true),
                    ]
                );
            }
        });
    }

    public function require(int $organizationId, string $mappingKey): ChartOfAccount
    {
        $this->ensureDefaults($organizationId);

        $mapping = AccountMapping::query()
            ->with('account')
            ->where('organization_id', $organizationId)
            ->where('mapping_key', $mappingKey)
            ->first();

        if (! $mapping || ! $mapping->account) {
            throw new InvalidArgumentException(
                "Accounting account mapping '{$mappingKey}' is not configured. Configure it under Accounting Settings before posting."
            );
        }

        return $mapping->account;
    }

    public function find(int $organizationId, string $mappingKey): ?ChartOfAccount
    {
        $this->ensureDefaults($organizationId);

        return AccountMapping::query()
            ->with('account')
            ->where('organization_id', $organizationId)
            ->where('mapping_key', $mappingKey)
            ->first()
            ?->account;
    }

    /**
     * @return array<string, array{mapping_key: string, account_id: int|null, account_code: string|null, account_name: string|null, configured: bool}>
     */
    public function listForOrganization(int $organizationId): array
    {
        $this->ensureDefaults($organizationId);
        $rows = AccountMapping::query()
            ->with('account')
            ->where('organization_id', $organizationId)
            ->get()
            ->keyBy('mapping_key');

        $out = [];
        foreach (array_keys(self::DEFAULT_CODE_MAP) as $key) {
            $row = $rows->get($key);
            $out[$key] = [
                'mapping_key' => $key,
                'account_id' => $row?->chart_of_account_id,
                'account_code' => $row?->account?->code,
                'account_name' => $row?->account?->name,
                'configured' => (bool) $row?->account,
                'is_required' => in_array($key, AccountMapping::requiredKeys(), true),
            ];
        }

        return $out;
    }

    public function upsert(int $organizationId, string $mappingKey, int $accountId): AccountMapping
    {
        if (! array_key_exists($mappingKey, self::DEFAULT_CODE_MAP)) {
            throw new InvalidArgumentException("Unknown mapping key: {$mappingKey}");
        }

        $account = ChartOfAccount::query()
            ->where('organization_id', $organizationId)
            ->whereKey($accountId)
            ->firstOrFail();

        return AccountMapping::query()->updateOrCreate(
            [
                'organization_id' => $organizationId,
                'mapping_key' => $mappingKey,
            ],
            [
                'chart_of_account_id' => $account->id,
                'is_required' => in_array($mappingKey, AccountMapping::requiredKeys(), true),
            ]
        );
    }
}
