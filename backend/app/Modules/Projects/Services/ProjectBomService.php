<?php

namespace App\Modules\Projects\Services;

use App\Modules\Inventory\Services\StockService;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectBomItem;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Solar\Models\ProjectBom;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProjectBomService
{
    public function __construct(
        protected StockService $stock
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
        if ($bom->status !== 'draft') {
            throw new InvalidArgumentException('Only draft BOMs can be approved.');
        }

        $bom->update([
            'status' => 'approved',
            'approved_by' => $userId,
            'approved_at' => now(),
        ]);

        return $bom->fresh(['lineItems.product', 'approver']);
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
                $unitCost = (float) $line->unit_price;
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
}
