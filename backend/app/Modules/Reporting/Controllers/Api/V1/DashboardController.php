<?php

namespace App\Modules\Reporting\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Reporting\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends ApiController
{
    public function overview(Request $request): JsonResponse
    {
        $service = new DashboardService($request->user()->organization_id);

        return $this->success($service->overview());
    }
}
