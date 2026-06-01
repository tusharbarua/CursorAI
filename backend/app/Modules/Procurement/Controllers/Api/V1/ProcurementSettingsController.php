<?php

namespace App\Modules\Procurement\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Procurement\Services\ProcurementSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProcurementSettingsController extends ApiController
{
    public function show(Request $request, ProcurementSettingsService $settings): JsonResponse
    {
        return $this->success($settings->getSettings($request->user()->organization_id));
    }

    public function updatePoTerms(Request $request, ProcurementSettingsService $settings): JsonResponse
    {
        if (! $request->user()->hasRole('super-admin')) {
            return $this->error('Only Super Admin can update procurement settings.', 403);
        }

        $validated = $request->validate([
            'po_general_terms' => ['required', 'string'],
        ]);

        $settings->updatePoGeneralTerms(
            $request->user()->organization_id,
            $validated['po_general_terms']
        );

        return $this->success(
            $settings->getSettings($request->user()->organization_id),
            'Procurement settings saved'
        );
    }
}
