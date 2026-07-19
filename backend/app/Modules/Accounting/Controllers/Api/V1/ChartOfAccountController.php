<?php

namespace App\Modules\Accounting\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\ChartOfAccountResource;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Services\ChartOfAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChartOfAccountController extends ApiController
{
    public function index(Request $request, ChartOfAccountService $service): JsonResponse
    {
        if ($request->boolean('flat')) {
            return $this->success(
                ChartOfAccountResource::collection(
                    $service->flatList($request->user()->organization_id)
                )
            );
        }

        return $this->success($service->tree($request->user()->organization_id));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'parent_id' => 'nullable|exists:chart_of_accounts,id',
            'code' => 'required|string|max:30',
            'name' => 'required|string|max:255',
            'root_type' => 'required|in:asset,liability,equity,income,expense',
            'account_type' => 'required|in:bank,cash,receivable,payable,vat_input,vat_output,inventory,cogs,other',
            'is_group' => 'boolean',
            'opening_balance' => 'nullable|numeric',
            'description' => 'nullable|string',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $account = ChartOfAccount::create([
            ...$validated,
            'organization_id' => $request->user()->organization_id,
            'is_active' => true,
            'is_system' => false,
            'currency' => 'BDT',
            'current_balance' => $validated['opening_balance'] ?? 0,
        ]);

        return $this->success(new ChartOfAccountResource($account), 'Account created', 201);
    }

    public function show(ChartOfAccount $chartOfAccount): JsonResponse
    {
        return $this->success(
            new ChartOfAccountResource($chartOfAccount->load('parent', 'children'))
        );
    }

    public function update(Request $request, ChartOfAccount $chartOfAccount): JsonResponse
    {
        if ($chartOfAccount->is_system) {
            return $this->error('System accounts cannot be modified', 403);
        }

        if (in_array($chartOfAccount->account_type, ['receivable', 'payable', 'vat_input', 'vat_output', 'inventory', 'cogs'], true)) {
            $validated = $request->validate([
                'name' => 'sometimes|string|max:255',
                'description' => 'nullable|string',
                'is_active' => 'boolean',
                'sort_order' => 'nullable|integer|min:0',
            ]);
            // Control accounts: name/active only — never change type/code/parent via API.
            $chartOfAccount->update($validated);

            return $this->success(new ChartOfAccountResource($chartOfAccount->fresh()));
        }

        $chartOfAccount->update($request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]));

        return $this->success(new ChartOfAccountResource($chartOfAccount->fresh()));
    }

    public function destroy(ChartOfAccount $chartOfAccount): JsonResponse
    {
        if ($chartOfAccount->is_system) {
            return $this->error('System accounts cannot be deleted', 403);
        }

        if (in_array($chartOfAccount->account_type, ['receivable', 'payable', 'vat_input', 'vat_output', 'inventory', 'cogs', 'bank', 'cash'], true)) {
            return $this->error('Control accounts cannot be deleted', 403);
        }

        if ($chartOfAccount->journalLines()->exists()) {
            return $this->error('Account has journal activity and cannot be deleted', 422);
        }

        $chartOfAccount->delete();

        return $this->success(null, 'Account deleted');
    }
}
