<?php

namespace App\Modules\Solar\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Solar\Services\RoiCalculatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CalculatorController extends ApiController
{
    public function roi(Request $request, RoiCalculatorService $calculator): JsonResponse
    {
        $validated = $request->validate([
            'capacity_kw' => 'required|numeric|min:0.1',
            'system_cost' => 'required|numeric|min:0',
            'tariff_bdt_per_kwh' => 'nullable|numeric|min:0',
            'annual_generation_kwh' => 'nullable|numeric|min:0',
            'self_consumption_percent' => 'nullable|numeric|min:0|max:100',
            'tariff_escalation_percent' => 'nullable|numeric|min:0',
            'discount_rate_percent' => 'nullable|numeric|min:0',
            'analysis_years' => 'nullable|integer|min:1|max:30',
        ]);

        return $this->success($calculator->calculate($validated));
    }
}
