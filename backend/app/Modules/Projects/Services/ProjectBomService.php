<?php

namespace App\Modules\Projects\Services;

use App\Modules\Core\Services\NotificationService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectBomCosting;
use App\Modules\Projects\Models\ProjectBomCostingItem;
use App\Modules\Projects\Models\ProjectBomItem;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Solar\Models\ProjectBom;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProjectBomService
{
    public function __construct(
        protected StockService $stock,
        protected ProjectActivityLogService $activity,
        protected NotificationService $notifications
    ) {}

    public function listForProject(Project $project): \Illuminate\Database\Eloquent\Collection
    {
        return $project->boms()->with(['lineItems.product', 'approver', 'creator', 'quotation'])->get();
    }

    public function create(Project $project, int $userId, array $data = []): ProjectBom
    {
        return ProjectBom::create([
            'organization_id' => $project->organization_id,
            'project_id' => $project->id,
            'quotation_id' => $data['quotation_id'] ?? null,
            'version' => $data['version'] ?? '1.0',
            'status' => 'draft',
            'created_by' => $userId,
        ]);
    }

    public function approve(ProjectBom $bom, int $userId): ProjectBom
    {
        if (! in_array($bom->status, ['draft', 'submitted'], true)) {
            throw new InvalidArgumentException('Only draft or submitted BOMs can be approved.');
        }

        $bom->update([
            'status' => 'approved',
            'approved_by' => $userId,
            'approved_at' => now(),
            'is_locked' => true,
        ]);

        $this->activity->log(
            $bom->project,
            'bom_approved',
            'BOM approved',
            $userId,
            ['bom_id' => $bom->id],
            null,
            null,
            $bom->id
        );

        $this->notifications->notifyProjectBomApproved(
            $bom->organization_id,
            [
                'project_id' => $bom->project_id,
                'project_code' => $bom->project->project_code,
                'href' => "/projects/{$bom->project_id}?tab=bom",
            ],
            $userId
        );

        return $bom->fresh(['lineItems.product', 'approver']);
    }

    public function submit(ProjectBom $bom, int $userId): ProjectBom
    {
        if ($bom->status !== 'draft') {
            throw new InvalidArgumentException('Only draft BOMs can be submitted.');
        }

        $bom->update([
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        return $bom->fresh(['lineItems.product']);
    }

    public function reject(ProjectBom $bom, int $userId, string $reason): ProjectBom
    {
        if (! in_array($bom->status, ['submitted', 'approved'], true)) {
            throw new InvalidArgumentException('BOM cannot be rejected in current status.');
        }

        $bom->update([
            'status' => 'rejected',
            'rejected_by' => $userId,
            'rejected_at' => now(),
            'rejection_reason' => $reason,
            'is_locked' => false,
        ]);

        return $bom->fresh(['lineItems.product']);
    }

    public function reopen(ProjectBom $bom, int $userId): ProjectBom
    {
        if (! in_array($bom->status, ['submitted', 'approved', 'finalized'], true)) {
            throw new InvalidArgumentException('Only submitted, approved, or finalized BOMs can be reopened.');
        }

        $bom->update([
            'status' => 'draft',
            'is_locked' => false,
            'submitted_at' => null,
            'approved_by' => null,
            'approved_at' => null,
            'finalized_by' => null,
            'finalized_at' => null,
        ]);

        $this->activity->log(
            $bom->project,
            'bom_reopened',
            'BOM reopened for editing',
            $userId,
            ['bom_id' => $bom->id],
            null,
            null,
            $bom->id
        );

        return $bom->fresh(['lineItems.product', 'approver']);
    }

    public function syncItems(ProjectBom $bom, array $items, int $userId): ProjectBom
    {
        if (! in_array($bom->status, ['draft', 'rejected'], true)) {
            throw new InvalidArgumentException(
                'BOM can only be edited while in draft or rejected status. Reopen it to make changes.'
            );
        }

        return DB::transaction(function () use ($bom, $items) {
            $bom->lineItems()->delete();
            $estimatedCost = 0.0;
            $lineNumber = 1;

            foreach ($items as $item) {
                $qty = (float) ($item['required_quantity'] ?? $item['quantity'] ?? 0);
                $unitCost = (float) ($item['unit_cost'] ?? 0);

                ProjectBomItem::create([
                    'organization_id' => $bom->organization_id,
                    'project_bom_id' => $bom->id,
                    'product_id' => $item['product_id'] ?? null,
                    'line_number' => $lineNumber++,
                    'description' => $item['description'],
                    'unit' => $item['unit'] ?? 'pcs',
                    'required_quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'procurement_category' => $item['procurement_category'] ?? 'product',
                    'remarks' => $item['remarks'] ?? null,
                ]);

                $estimatedCost += $qty * $unitCost;
            }

            $bom->update(['estimated_cost' => round($estimatedCost, 4)]);

            return $bom->fresh(['lineItems.product']);
        });
    }

    public function reserveStock(ProjectBom $bom, int $userId, int $warehouseId): ProjectBom
    {
        if ($bom->status !== 'approved') {
            throw new InvalidArgumentException('BOM must be approved before reserving stock.');
        }

        return DB::transaction(function () use ($bom, $userId, $warehouseId) {
            $bom->load('lineItems.product', 'project');

            foreach ($bom->lineItems as $item) {
                if (! $item->product_id) {
                    continue;
                }

                $toReserve = (float) $item->required_quantity - (float) $item->reserved_quantity;
                if ($toReserve <= 0) {
                    continue;
                }

                $this->stock->reserve($bom->organization_id, $userId, [
                    'warehouse_id' => $warehouseId,
                    'product_id' => $item->product_id,
                    'quantity' => $toReserve,
                    'reference_type' => ProjectBom::class,
                    'reference_id' => $bom->id,
                ]);

                $item->update([
                    'reserved_quantity' => (float) $item->reserved_quantity + $toReserve,
                ]);
            }

            $bom->update(['status' => 'issued']);

            return $bom->fresh(['lineItems.product']);
        });
    }

    public function syncItemsFromQuotation(ProjectBom $bom, Quotation $quotation): ProjectBom
    {
        return DB::transaction(function () use ($bom, $quotation) {
            $bom->lineItems()->delete();

            $estimatedCost = 0.0;
            $lineNumber = 1;

            foreach ($quotation->lines()->where('is_optional', false)->orderBy('sort_order')->get() as $line) {
                $productCost = $line->product?->cost_price;
                $unitCost = $productCost !== null ? (float) $productCost : (float) ($line->product?->unit_cost ?? 0);
                $qty = (float) $line->quantity;

                ProjectBomItem::create([
                    'organization_id' => $bom->organization_id,
                    'project_bom_id' => $bom->id,
                    'product_id' => $line->product_id,
                    'line_number' => $lineNumber++,
                    'description' => $line->description,
                    'unit' => $line->unit ?? 'pcs',
                    'required_quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'procurement_category' => $line->item_type ?? 'product',
                ]);

                $estimatedCost += $qty * $unitCost;
            }

            $bom->update(['estimated_cost' => round($estimatedCost, 4)]);

            return $bom->fresh(['lineItems.product']);
        });
    }

    public function getOrCreateCosting(ProjectBom $bom): ProjectBomCosting
    {
        $costing = ProjectBomCosting::query()->firstOrCreate(
            [
                'project_bom_id' => $bom->id,
            ],
            [
                'organization_id' => $bom->organization_id,
                'project_id' => $bom->project_id,
                'status' => 'draft',
            ]
        );

        if ($costing->items()->count() === 0) {
            $this->seedCostingFromBom($costing, $bom);
        }

        return $costing->fresh(['items.product', 'items.bomItem']);
    }

    public function saveCosting(ProjectBom $bom, array $items): ProjectBomCosting
    {
        if (! in_array($bom->status, ['approved', 'finalized'], true)) {
            throw new InvalidArgumentException('BOM must be approved before costing can be saved.');
        }

        return DB::transaction(function () use ($bom, $items) {
            $costing = $this->getOrCreateCosting($bom);
            $costing->items()->delete();

            $total = 0.0;
            $lineNumber = 1;

            foreach ($items as $item) {
                $qty = (float) ($item['quantity'] ?? $item['required_quantity'] ?? 0);
                $unitCost = (float) ($item['unit_cost'] ?? 0);
                $lineTotal = round($qty * $unitCost, 4);
                $total += $lineTotal;

                ProjectBomCostingItem::create([
                    'organization_id' => $bom->organization_id,
                    'project_bom_costing_id' => $costing->id,
                    'project_bom_item_id' => $item['project_bom_item_id'] ?? null,
                    'product_id' => $item['product_id'] ?? null,
                    'line_number' => $lineNumber++,
                    'description' => $item['description'],
                    'quantity' => $qty,
                    'unit' => $item['unit'] ?? 'pcs',
                    'unit_cost' => $unitCost,
                    'total_cost' => $lineTotal,
                ]);
            }

            $costing->update(['total_cost' => round($total, 4)]);

            return $costing->fresh(['items.product', 'items.bomItem']);
        });
    }

    public function finalizeCosting(ProjectBom $bom, int $userId): ProjectBomCosting
    {
        if ($bom->status !== 'approved') {
            throw new InvalidArgumentException('BOM must be approved before costing finalization.');
        }

        return DB::transaction(function () use ($bom, $userId) {
            $costing = $this->getOrCreateCosting($bom);

            $costing->update([
                'status' => 'finalized',
                'finalized_by' => $userId,
                'finalized_at' => now(),
            ]);

            $bom->update([
                'status' => 'finalized',
                'actual_cost' => $costing->total_cost,
                'finalized_by' => $userId,
                'finalized_at' => now(),
            ]);

            $bom->project->update([
                'actual_bom_cost' => $costing->total_cost,
                'material_cost' => $costing->total_cost,
            ]);

            $this->activity->log(
                $bom->project,
                'bom_costing_finalized',
                'BOM costing finalized',
                $userId,
                ['total_cost' => $costing->total_cost],
                null,
                null,
                $bom->id
            );

            $this->notifications->notifyProjectBomCostingFinalized(
                $bom->organization_id,
                [
                    'project_id' => $bom->project_id,
                    'project_code' => $bom->project->project_code,
                    'total_cost' => $costing->total_cost,
                    'href' => "/projects/{$bom->project_id}?tab=financials",
                ],
                $userId
            );

            return $costing->fresh(['items.product']);
        });
    }

    protected function seedCostingFromBom(ProjectBomCosting $costing, ProjectBom $bom): void
    {
        $bom->load('lineItems.product');
        $total = 0.0;

        foreach ($bom->lineItems as $index => $item) {
            $unitCost = (float) ($item->product?->cost_price ?? $item->unit_cost ?? 0);
            $qty = (float) $item->required_quantity;
            $lineTotal = round($qty * $unitCost, 4);
            $total += $lineTotal;

            ProjectBomCostingItem::create([
                'organization_id' => $costing->organization_id,
                'project_bom_costing_id' => $costing->id,
                'project_bom_item_id' => $item->id,
                'product_id' => $item->product_id,
                'line_number' => $index + 1,
                'description' => $item->description,
                'quantity' => $qty,
                'unit' => $item->unit,
                'unit_cost' => $unitCost,
                'total_cost' => $lineTotal,
            ]);
        }

        $costing->update(['total_cost' => round($total, 4)]);
    }
}
