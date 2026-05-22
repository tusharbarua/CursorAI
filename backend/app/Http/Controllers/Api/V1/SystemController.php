<?php

namespace App\Http\Controllers\Api\V1;

use App\Modules\Core\Models\Organization;
use App\Services\OrganizationStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SystemController extends ApiController
{
    public function __construct(
        protected OrganizationStorageService $storage,
    ) {}

    public function storageUsage(Request $request): JsonResponse
    {
        $organization = Organization::query()->findOrFail($request->user()->organization_id);

        return $this->success($this->storage->usageSummary($organization));
    }
}
