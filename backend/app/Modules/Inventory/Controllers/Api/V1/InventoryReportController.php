<?php

namespace App\Modules\Inventory\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Inventory\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class InventoryReportController extends ApiController
{
    public function __construct(
        protected StockService $stock
    ) {}

    public function lowStock(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $warehouseId = $request->integer('warehouse_id') ?: null;
        $cacheKey = "inventory:low-stock:{$orgId}:".($warehouseId ?? 'all');

        $data = Cache::remember(
            $cacheKey,
            config('security.inventory_summary_cache_ttl', 300),
            fn () => $this->stock->lowStock($orgId, $warehouseId)
        );

        return $this->success($data);
    }

    public function warehouseSummary(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $warehouseId = $request->integer('warehouse_id') ?: null;
        $cacheKey = "inventory:warehouse-summary:{$orgId}:".($warehouseId ?? 'all');

        $data = Cache::remember(
            $cacheKey,
            config('security.inventory_summary_cache_ttl', 300),
            fn () => $this->stock->warehouseSummary($orgId, $warehouseId)
        );

        return $this->success($data);
    }
}
