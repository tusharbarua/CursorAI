<?php

namespace App\Modules\Accounting\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Accounting\Models\TaxCode;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\TaxCalculationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountingSettingsController extends ApiController
{
    public function __construct(
        protected AccountMappingService $mappings,
        protected TaxCalculationService $tax
    ) {}

    public function mappings(Request $request): JsonResponse
    {
        return $this->success($this->mappings->listForOrganization($request->user()->organization_id));
    }

    public function updateMapping(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mapping_key' => ['required', 'string', 'max:64'],
            'chart_of_account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
        ]);

        $row = $this->mappings->upsert(
            $request->user()->organization_id,
            $data['mapping_key'],
            (int) $data['chart_of_account_id']
        );

        return $this->success($row->load('account'), 'Account mapping saved');
    }

    public function taxCodes(Request $request): JsonResponse
    {
        return $this->success($this->tax->listActive($request->user()->organization_id));
    }

    public function storeTaxCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:255'],
            'treatment' => ['required', 'string', 'max:30'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'applies_to_sales' => ['sometimes', 'boolean'],
            'applies_to_purchases' => ['sometimes', 'boolean'],
            'recoverable_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'description' => ['nullable', 'string'],
        ]);

        $this->tax->ensureDefaultTaxCodes($request->user()->organization_id);

        $code = TaxCode::query()->updateOrCreate(
            [
                'organization_id' => $request->user()->organization_id,
                'code' => $data['code'],
            ],
            [
                'name' => $data['name'],
                'treatment' => $data['treatment'],
                'rate' => $data['rate'],
                'applies_to_sales' => $data['applies_to_sales'] ?? true,
                'applies_to_purchases' => $data['applies_to_purchases'] ?? true,
                'recoverable_percent' => $data['recoverable_percent'] ?? 100,
                'description' => $data['description'] ?? null,
                'is_active' => true,
            ]
        );

        return $this->success($code, 'Tax code saved');
    }
}
