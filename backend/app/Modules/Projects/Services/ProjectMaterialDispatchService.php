<?php

namespace App\Modules\Projects\Services;

use App\Modules\Inventory\Services\StockService;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectMaterialDispatch;
use App\Modules\Projects\Models\ProjectMaterialDispatchItem;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProjectMaterialDispatchService
{
    public function __construct(
        protected StockService $stock
    ) {}

    public function listForProject(Project $project): \Illuminate\Database\Eloquent\Collection
    {
        return $project->materialDispatches()
            ->with(['items.product', 'items.bomItem', 'warehouse', 'dispatcher'])
            ->orderByDesc('dispatch_date')
            ->get();
    }

    public function create(Project $project, int $userId, array $data): ProjectMaterialDispatch
    {
        return DB::transaction(function () use ($project, $userId, $data) {
            $lines = $data['items'] ?? [];
            unset($data['items']);

            $dispatch = ProjectMaterialDispatch::create(array_merge($data, [
                'organization_id' => $project->organization_id,
                'project_id' => $project->id,
                'dispatch_number' => $data['dispatch_number'] ?? $this->nextDispatchNumber($project->organization_id),
                'dispatch_date' => $data['dispatch_date'] ?? now()->toDateString(),
                'status' => 'draft',
                'dispatched_by' => $userId,
            ]));

            foreach ($lines as $line) {
                ProjectMaterialDispatchItem::create(array_merge($line, [
                    'organization_id' => $project->organization_id,
                    'project_material_dispatch_id' => $dispatch->id,
                ]));
            }

            return $dispatch->fresh(['items.product', 'warehouse']);
        });
    }

    public function dispatch(ProjectMaterialDispatch $dispatch, int $userId): ProjectMaterialDispatch
    {
        if ($dispatch->status !== 'draft') {
            throw new InvalidArgumentException('Only draft dispatches can be dispatched.');
        }

        return DB::transaction(function () use ($dispatch, $userId) {
            $dispatch->load(['items.product', 'items.bomItem', 'project']);

            foreach ($dispatch->items as $item) {
                if (! $item->product_id || (float) $item->quantity <= 0) {
                    continue;
                }

                $this->stock->stockOut($dispatch->organization_id, $userId, [
                    'warehouse_id' => $dispatch->warehouse_id,
                    'product_id' => $item->product_id,
                    'quantity' => (float) $item->quantity,
                    'reference_type' => ProjectMaterialDispatch::class,
                    'reference_id' => $dispatch->id,
                    'project_id' => $dispatch->project_id,
                    'batch_number' => $item->batch_number,
                    'serial_number' => $item->serial_number,
                ]);

                if ($item->bomItem) {
                    $item->bomItem->update([
                        'delivered_quantity' => (float) $item->bomItem->delivered_quantity + (float) $item->quantity,
                    ]);
                }
            }

            $dispatch->update(['status' => 'dispatched']);

            return $dispatch->fresh(['items.product', 'warehouse']);
        });
    }

    public function confirmReceive(ProjectMaterialDispatch $dispatch, array $data): ProjectMaterialDispatch
    {
        if (! in_array($dispatch->status, ['dispatched', 'partial'], true)) {
            throw new InvalidArgumentException('Dispatch must be dispatched before confirming receipt.');
        }

        return DB::transaction(function () use ($dispatch, $data) {
            foreach ($data['items'] ?? [] as $lineData) {
                $item = $dispatch->items()->find($lineData['id'] ?? null);
                if (! $item) {
                    continue;
                }

                $item->update([
                    'quantity_damaged' => $lineData['quantity_damaged'] ?? $item->quantity_damaged,
                ]);
            }

            $dispatch->update([
                'status' => 'received',
                'received_by_name' => $data['received_by_name'] ?? $dispatch->received_by_name,
                'received_at' => now(),
                'signature_notes' => $data['signature_notes'] ?? $dispatch->signature_notes,
            ]);

            return $dispatch->fresh(['items.product']);
        });
    }

    public function recordInstallation(ProjectMaterialDispatch $dispatch, array $items): ProjectMaterialDispatch
    {
        return DB::transaction(function () use ($dispatch, $items) {
            foreach ($items as $lineData) {
                $item = $dispatch->items()->find($lineData['id'] ?? null);
                if (! $item) {
                    continue;
                }

                $installedQty = (float) ($lineData['quantity_installed'] ?? 0);
                $item->update(['quantity_installed' => $installedQty]);

                if ($item->bomItem) {
                    $item->bomItem->update([
                        'installed_quantity' => (float) $item->bomItem->installed_quantity + $installedQty,
                    ]);
                }
            }

            return $dispatch->fresh(['items.bomItem']);
        });
    }

    protected function nextDispatchNumber(int $organizationId): string
    {
        $count = ProjectMaterialDispatch::withTrashed()
            ->where('organization_id', $organizationId)
            ->count() + 1;

        return 'MD-' . now()->format('Y') . '-' . str_pad((string) $count, 5, '0', STR_PAD_LEFT);
    }
}
