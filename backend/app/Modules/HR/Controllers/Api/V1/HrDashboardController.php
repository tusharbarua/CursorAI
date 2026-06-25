<?php

namespace App\Modules\HR\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\HR\Services\HrDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HrDashboardController extends ApiController
{
    public function __construct(
        protected HrDashboardService $dashboard
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->success($this->dashboard->stats($request->user()->organization_id));
    }
}
