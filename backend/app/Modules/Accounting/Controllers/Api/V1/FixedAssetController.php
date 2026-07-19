<?php

namespace App\Modules\Accounting\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Accounting\Models\FixedAsset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FixedAssetController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $rows = FixedAsset::query()
            ->where('organization_id', $request->user()->organization_id)
            ->orderBy('asset_code')
            ->get()
            ->map(fn (FixedAsset $asset) => [
                ...$asset->toArray(),
                'book_value' => $asset->bookValue(),
            ]);

        return $this->success($rows);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $data = $request->validate([
            'asset_code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:60'],
            'acquisition_date' => ['nullable', 'date'],
            'acquisition_cost' => ['nullable', 'numeric', 'min:0'],
            'salvage_value' => ['nullable', 'numeric', 'min:0'],
            'useful_life_months' => ['nullable', 'integer', 'min:1'],
            'depreciation_method' => ['nullable', 'string', 'max:30'],
            'asset_account_id' => ['nullable', 'integer', 'exists:chart_of_accounts,id'],
            'notes' => ['nullable', 'string'],
        ]);

        $asset = FixedAsset::query()->create([
            ...$data,
            'organization_id' => $orgId,
            'currency' => 'BDT',
            'exchange_rate' => 1,
            'status' => 'active',
            'accumulated_depreciation' => 0,
        ]);

        return $this->success([
            ...$asset->toArray(),
            'book_value' => $asset->bookValue(),
        ], 'Fixed asset created', 201);
    }
}
