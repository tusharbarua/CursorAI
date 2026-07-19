<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\TaxCode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TaxCalculationService
{
    public function __construct(
        protected AccountMappingService $mappings
    ) {}

    public function ensureDefaultTaxCodes(int $organizationId): void
    {
        $defaults = [
            [
                'code' => 'VAT15',
                'name' => 'Standard VAT 15%',
                'treatment' => TaxCode::TREATMENT_STANDARD,
                'rate' => 15,
            ],
            [
                'code' => 'VAT0',
                'name' => 'Zero-rated VAT',
                'treatment' => TaxCode::TREATMENT_ZERO_RATED,
                'rate' => 0,
            ],
            [
                'code' => 'EXEMPT',
                'name' => 'VAT Exempt',
                'treatment' => TaxCode::TREATMENT_EXEMPT,
                'rate' => 0,
            ],
            [
                'code' => 'OOS',
                'name' => 'Out of Scope',
                'treatment' => TaxCode::TREATMENT_OUT_OF_SCOPE,
                'rate' => 0,
            ],
        ];

        DB::transaction(function () use ($organizationId, $defaults) {
            $output = $this->mappings->find($organizationId, \App\Modules\Accounting\Models\AccountMapping::KEY_OUTPUT_VAT);
            $input = $this->mappings->find($organizationId, \App\Modules\Accounting\Models\AccountMapping::KEY_INPUT_VAT);

            foreach ($defaults as $row) {
                TaxCode::query()->firstOrCreate(
                    [
                        'organization_id' => $organizationId,
                        'code' => $row['code'],
                    ],
                    [
                        'name' => $row['name'],
                        'treatment' => $row['treatment'],
                        'rate' => $row['rate'],
                        'applies_to_sales' => true,
                        'applies_to_purchases' => true,
                        'recoverable_percent' => 100,
                        'output_vat_account_id' => $output?->id,
                        'input_vat_account_id' => $input?->id,
                        'is_active' => true,
                    ]
                );
            }
        });
    }

    /**
     * @return array{taxable: float, tax: float, total: float, treatment: string, rate: float, tax_code_id: int|null}
     */
    public function calculate(
        int $organizationId,
        float $amount,
        bool $vatInclusive = false,
        ?TaxCode $taxCode = null,
        ?float $fallbackRate = null
    ): array {
        $this->ensureDefaultTaxCodes($organizationId);

        if (! $taxCode) {
            $rate = $fallbackRate ?? 15.0;
            $taxCode = TaxCode::query()
                ->where('organization_id', $organizationId)
                ->where('treatment', TaxCode::TREATMENT_STANDARD)
                ->where('rate', $rate)
                ->where('is_active', true)
                ->first();
        }

        $treatment = $taxCode?->treatment ?? TaxCode::TREATMENT_STANDARD;
        $rate = $taxCode ? (float) $taxCode->rate : (float) ($fallbackRate ?? 15);

        if (in_array($treatment, [TaxCode::TREATMENT_ZERO_RATED, TaxCode::TREATMENT_EXEMPT, TaxCode::TREATMENT_OUT_OF_SCOPE], true)
            || $rate <= 0) {
            return [
                'taxable' => round($amount, 4),
                'tax' => 0.0,
                'total' => round($amount, 4),
                'treatment' => $treatment,
                'rate' => $rate,
                'tax_code_id' => $taxCode?->id,
            ];
        }

        if ($vatInclusive) {
            $taxable = round($amount / (1 + ($rate / 100)), 4);
            $tax = round($amount - $taxable, 4);

            return [
                'taxable' => $taxable,
                'tax' => $tax,
                'total' => round($amount, 4),
                'treatment' => $treatment,
                'rate' => $rate,
                'tax_code_id' => $taxCode?->id,
            ];
        }

        $tax = round($amount * ($rate / 100), 4);

        return [
            'taxable' => round($amount, 4),
            'tax' => $tax,
            'total' => round($amount + $tax, 4),
            'treatment' => $treatment,
            'rate' => $rate,
            'tax_code_id' => $taxCode?->id,
        ];
    }

    public function resolveByCode(int $organizationId, string $code): TaxCode
    {
        $this->ensureDefaultTaxCodes($organizationId);

        $tax = TaxCode::query()
            ->where('organization_id', $organizationId)
            ->where('code', $code)
            ->where('is_active', true)
            ->first();

        if (! $tax) {
            throw new InvalidArgumentException("Tax code {$code} was not found.");
        }

        return $tax;
    }

    public function listActive(int $organizationId): Collection
    {
        $this->ensureDefaultTaxCodes($organizationId);

        return TaxCode::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->orderBy('code')
            ->get();
    }
}
