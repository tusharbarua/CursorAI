<?php

namespace App\Modules\Core\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\UserSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityLogController extends ApiController
{
    public function auditLogs(Request $request): JsonResponse
    {
        $query = AuditLog::query()
            ->where('organization_id', $request->user()->organization_id)
            ->with('user:id,name,email')
            ->latest();

        if ($module = $request->query('filter.module')) {
            $query->where('module', $module);
        }

        return $this->paginated($query->paginate($request->integer('per_page', 50)));
    }

    public function sessions(Request $request): JsonResponse
    {
        $query = UserSession::query()
            ->where('organization_id', $request->user()->organization_id)
            ->with('user:id,name,email')
            ->latest('last_activity_at');

        return $this->paginated($query->paginate($request->integer('per_page', 50)));
    }
}
