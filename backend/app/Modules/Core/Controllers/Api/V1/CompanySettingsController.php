<?php

namespace App\Modules\Core\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Core\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanySettingsController extends ApiController
{
    public function show(Request $request, SettingService $settings): JsonResponse
    {
        return $this->success($settings->getAll($request->user()->organization_id));
    }

    public function updateOrganization(Request $request, SettingService $settings): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'legal_name' => 'nullable|string|max:255',
            'tin_number' => 'nullable|string|max:20',
            'bin_number' => 'nullable|string|max:20',
            'trade_license' => 'nullable|string|max:50',
            'email' => 'nullable|email',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'district' => 'nullable|string|max:100',
            'currency' => 'nullable|string|size:3',
            'default_vat_rate' => 'nullable|numeric|min:0|max:100',
            'timezone' => 'nullable|string|max:50',
            'locale' => 'nullable|string|max:10',
        ]);

        $org = $settings->updateOrganization($request->user()->organization_id, $validated);

        return $this->success($org, 'Organization updated');
    }

    public function updateSettings(Request $request, SettingService $settings): JsonResponse
    {
        $validated = $request->validate([
            'group' => 'required|string|max:50',
            'settings' => 'required|array',
        ]);

        if ($validated['group'] === 'banking') {
            $validated['settings'] = \App\Support\CompanyBankDetails::sanitize($validated['settings']);
        }

        $settings->upsert(
            $request->user()->organization_id,
            $validated['group'],
            $validated['settings']
        );

        return $this->success(
            $settings->getGroup($request->user()->organization_id, $validated['group']),
            'Settings saved'
        );
    }
}
