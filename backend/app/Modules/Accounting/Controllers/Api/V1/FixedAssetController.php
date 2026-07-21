<?php

namespace App\Modules\Accounting\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Accounting\Models\FixedAsset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FixedAssetController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $rows = FixedAsset::query()
            ->where('organization_id', $request->user()->organization_id)
            ->with(['assetAccount:id,code,name'])
            ->orderBy('asset_code')
            ->get()
            ->map(fn (FixedAsset $asset) => $this->assetPayload($asset));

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
            'in_service_date' => ['nullable', 'date'],
            'acquisition_cost' => ['nullable', 'numeric', 'min:0'],
            'salvage_value' => ['nullable', 'numeric', 'min:0'],
            'useful_life_months' => ['nullable', 'integer', 'min:1'],
            'depreciation_method' => ['nullable', 'string', 'max:30'],
            'asset_account_id' => ['nullable', 'integer', 'exists:chart_of_accounts,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'vendor_bill_id' => ['nullable', 'integer', 'exists:vendor_bills,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'location' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ]);

        $asset = FixedAsset::query()->create([
            ...$data,
            'organization_id' => $orgId,
            'currency' => 'BDT',
            'exchange_rate' => 1,
            'status' => 'draft',
            'accumulated_depreciation' => 0,
        ]);

        return $this->success($this->assetPayload($asset->fresh()), 'Fixed asset created', 201);
    }

    public function show(FixedAsset $fixedAsset): JsonResponse
    {
        $this->authorizeAsset($fixedAsset);

        return $this->success($this->assetPayload($fixedAsset->load(['assetAccount:id,code,name'])));
    }

    public function update(Request $request, FixedAsset $fixedAsset): JsonResponse
    {
        $this->authorizeAsset($fixedAsset);

        if ($fixedAsset->status === 'disposed') {
            return $this->error('Disposed assets cannot be edited.', 422);
        }

        if ($fixedAsset->status !== 'draft' && $request->hasAny([
            'acquisition_cost', 'acquisition_date', 'asset_account_id',
        ])) {
            return $this->error('Only draft assets can change cost, date, or GL account.', 422);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:60'],
            'acquisition_date' => ['nullable', 'date'],
            'in_service_date' => ['nullable', 'date'],
            'acquisition_cost' => ['nullable', 'numeric', 'min:0'],
            'salvage_value' => ['nullable', 'numeric', 'min:0'],
            'useful_life_months' => ['nullable', 'integer', 'min:1'],
            'depreciation_method' => ['nullable', 'string', 'max:30'],
            'asset_account_id' => ['nullable', 'integer', 'exists:chart_of_accounts,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'vendor_bill_id' => ['nullable', 'integer', 'exists:vendor_bills,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'location' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ]);

        $fixedAsset->update($data);

        return $this->success($this->assetPayload($fixedAsset->fresh()->load(['assetAccount:id,code,name'])), 'Fixed asset updated');
    }

    public function activate(Request $request, FixedAsset $fixedAsset): JsonResponse
    {
        $this->authorizeAsset($fixedAsset);

        if ($fixedAsset->status !== 'draft') {
            return $this->error('Only draft assets can be placed in service.', 422);
        }

        $data = $request->validate([
            'in_service_date' => ['required', 'date'],
        ]);

        $fixedAsset->update([
            'in_service_date' => $data['in_service_date'],
            'status' => 'active',
        ]);

        return $this->success($this->assetPayload($fixedAsset->fresh()), 'Asset placed in service');
    }

    public function dispose(Request $request, FixedAsset $fixedAsset): JsonResponse
    {
        $this->authorizeAsset($fixedAsset);

        if ($fixedAsset->status === 'disposed') {
            return $this->error('Asset is already disposed.', 422);
        }

        $data = $request->validate([
            'disposal_date' => ['required', 'date'],
            'disposal_proceeds' => ['nullable', 'numeric', 'min:0'],
            'disposal_notes' => ['nullable', 'string'],
        ]);

        $bookValue = $fixedAsset->bookValue();
        $proceeds = round((float) ($data['disposal_proceeds'] ?? 0), 4);
        $gainLoss = round($proceeds - $bookValue, 4);

        $fixedAsset->update([
            'status' => 'disposed',
            'disposal_date' => $data['disposal_date'],
            'disposal_proceeds' => $proceeds,
            'disposal_gain_loss' => $gainLoss,
            'notes' => trim(($fixedAsset->notes ? $fixedAsset->notes."\n" : '').($data['disposal_notes'] ?? '')),
        ]);

        return $this->success([
            ...$this->assetPayload($fixedAsset->fresh()),
            'disposal_gain_loss' => $gainLoss,
            'depreciation_posting' => 'deferred',
            'message' => 'Disposal recorded. Automated depreciation journal posting is deferred.',
        ], 'Asset disposed');
    }

    /**
     * @return array<string, mixed>
     */
    protected function assetPayload(FixedAsset $asset): array
    {
        return [
            ...$asset->toArray(),
            'book_value' => $asset->bookValue(),
            'depreciation_posting' => 'deferred',
            'audit_history' => [
                ['event' => 'created', 'at' => $asset->created_at?->toIso8601String()],
                $asset->in_service_date ? ['event' => 'in_service', 'at' => $asset->in_service_date] : null,
                $asset->disposal_date ? ['event' => 'disposed', 'at' => $asset->disposal_date] : null,
            ],
        ];
    }

    protected function authorizeAsset(FixedAsset $asset): void
    {
        if ((int) $asset->organization_id !== (int) request()->user()->organization_id) {
            abort(404);
        }
    }
}
