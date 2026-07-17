<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class ProjectResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_code' => $this->project_code,
            'name' => $this->name,
            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded('customer'),
            'lead_id' => $this->lead_id,
            'lead' => $this->whenLoaded('lead'),
            'quotation_id' => $this->quotation_id,
            'quotation' => $this->whenLoaded('quotation'),
            'sales_order_id' => $this->sales_order_id,
            'project_type' => $this->project_type,
            'status' => $this->status,
            'current_stage' => $this->current_stage,
            'stage_number' => $this->stage_number,
            'stage_template' => $this->stage_template,
            'capacity_kw' => $this->capacity_kw,
            'contract_value' => $this->contract_value,
            'quotation_value' => $this->quotation_value,
            'projected_cost' => $this->projected_cost,
            'projected_profit' => $this->projected_profit,
            'projected_profit_margin_percent' => $this->projected_profit_margin_percent,
            'actual_bom_cost' => $this->actual_bom_cost,
            'vat_amount' => $this->vat_amount,
            'budget_amount' => $this->budget_amount,
            'material_cost' => $this->material_cost,
            'labor_cost' => $this->labor_cost,
            'misc_cost' => $this->misc_cost,
            'actual_cost' => $this->actual_cost,
            'retention_percent' => $this->retention_percent,
            'retention_amount' => $this->retention_amount,
            'payment_status' => $this->payment_status,
            'start_date' => $this->start_date?->format('Y-m-d'),
            'target_completion_date' => $this->target_completion_date?->format('Y-m-d'),
            'actual_completion_date' => $this->actual_completion_date?->format('Y-m-d'),
            'site_address' => $this->site_address,
            'district' => $this->district,
            'upazila' => $this->upazila,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'grid_type' => $this->grid_type,
            'bpdb_division' => $this->bpdb_division,
            'technical_specs' => $this->technical_specs,
            'engineering_notes' => $this->engineering_notes,
            'procurement_status' => $this->procurement_status,
            'installation_progress' => $this->installation_progress,
            'testing_progress' => $this->testing_progress,
            'commissioning_status' => $this->commissioning_status,
            'net_metering_status' => $this->net_metering_status,
            'delivery_status' => $this->delivery_status,
            'project_manager_id' => $this->project_manager_id,
            'project_manager' => $this->whenLoaded('projectManager'),
            'site_supervisor_id' => $this->site_supervisor_id,
            'site_supervisor' => $this->whenLoaded('siteSupervisor'),
            'created_by' => $this->created_by,
            'creator' => $this->when(
                $this->relationLoaded('creator'),
                function () {
                    if (! $this->creator) {
                        return [
                            'id' => null,
                            'name' => 'Unknown/Legacy',
                            'roles' => [],
                        ];
                    }

                    return [
                        'id' => $this->creator->id,
                        'name' => $this->creator->name,
                        'roles' => $this->creator->relationLoaded('roles')
                            ? $this->creator->roles->pluck('name')->values()->all()
                            : [],
                    ];
                }
            ),
            'stages' => $this->whenLoaded('stages'),
            'milestones' => $this->whenLoaded('milestones'),
            'tasks' => ProjectTaskResource::collection($this->whenLoaded('tasks')),
            'team_members' => $this->whenLoaded('teamMembers'),
            'boms' => ProjectBomResource::collection($this->whenLoaded('boms')),
            'material_dispatches' => ProjectMaterialDispatchResource::collection($this->whenLoaded('materialDispatches')),
            'stage_logs' => $this->whenLoaded('stageLogs'),
            'expenses' => $this->whenLoaded('expenses'),
            'site_reports' => ProjectSiteReportResource::collection($this->whenLoaded('siteReports')),
            'net_metering_tracker' => $this->when(
                $this->relationLoaded('netMeteringTracker') && $this->netMeteringTracker,
                fn () => new NetMeteringTrackerResource($this->netMeteringTracker)
            ),
            'net_metering' => $this->whenLoaded('netMeteringApplication'),
            'metadata' => $this->metadata,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
