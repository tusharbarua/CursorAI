<?php

namespace App\Modules\Sales\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Projects\Models\Project;
use App\Modules\Sales\Models\Lead;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LeadController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = Lead::query()
            ->where('organization_id', $request->user()->organization_id)
            ->with('customer');

        if ($stage = $request->query('filter.stage')) {
            $query->where('stage', $stage);
        }

        return $this->paginated($query->latest()->paginate($request->integer('per_page', 25)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => 'nullable|exists:customers,id',
            'contact_name' => 'required|string|max:255',
            'email' => 'nullable|email',
            'phone' => 'nullable|string|max:30',
            'source' => 'nullable|string|max:50',
            'stage' => 'nullable|string|max:50',
            'estimated_capacity_kw' => 'nullable|numeric|min:0',
            'estimated_value' => 'nullable|numeric|min:0',
            'district' => 'nullable|string|max:100',
            'address' => 'nullable|string',
            'project_type' => 'nullable|in:on_grid,off_grid,hybrid,net_metering',
            'assigned_to' => 'nullable|exists:users,id',
            'notes' => 'nullable|string',
        ]);

        $count = Lead::where('organization_id', $request->user()->organization_id)->count() + 1;

        $lead = Lead::create([
            ...$validated,
            'organization_id' => $request->user()->organization_id,
            'lead_number' => 'LEAD-' . now()->format('Y') . '-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT),
            'stage' => $validated['stage'] ?? 'lead',
        ]);

        return $this->success($lead->load('customer'), 'Lead created', 201);
    }

    public function show(Lead $lead): JsonResponse
    {
        return $this->success($lead->load(['customer', 'followUps']));
    }

    public function update(Request $request, Lead $lead): JsonResponse
    {
        $lead->update($request->validate([
            'contact_name' => 'sometimes|string|max:255',
            'stage' => 'nullable|string',
            'estimated_value' => 'nullable|numeric',
            'estimated_capacity_kw' => 'nullable|numeric',
            'assigned_to' => 'nullable|exists:users,id',
            'notes' => 'nullable|string',
        ]));

        return $this->success($lead->fresh(['customer']));
    }

    public function convert(Request $request, Lead $lead): JsonResponse
    {
        $request->mergeIfMissing([
            'name' => $lead->contact_name,
            'capacity_kw' => $lead->estimated_capacity_kw,
            'contract_value' => $lead->estimated_value,
            'project_type' => $lead->project_type,
            'site_address' => $lead->address,
            'district' => $lead->district,
        ]);

        $validated = $request->validate([
            'customer_id' => [
                'nullable',
                Rule::exists('customers', 'id')
                    ->where('organization_id', $lead->organization_id),
            ],
            'name' => 'required|string|max:255',
            'capacity_kw' => 'required|numeric|min:0',
            'contract_value' => 'nullable|numeric|min:0',
            'project_type' => 'required|in:on_grid,off_grid,hybrid,net_metering',
            'site_address' => 'nullable|string',
            'district' => 'nullable|string|max:100',
        ]);

        $count = Project::where('organization_id', $lead->organization_id)->count() + 1;

        $project = Project::create([
            'organization_id' => $lead->organization_id,
            'customer_id' => $validated['customer_id'] ?? $lead->customer_id,
            'lead_id' => $lead->id,
            'project_code' => 'PRJ-' . now()->format('Y') . '-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT),
            'name' => $validated['name'],
            'capacity_kw' => $validated['capacity_kw'],
            'contract_value' => $validated['contract_value'] ?? $lead->estimated_value,
            'project_type' => $validated['project_type'],
            'site_address' => $validated['site_address'] ?? $lead->address,
            'district' => $validated['district'] ?? $lead->district,
            'status' => 'active',
            'current_stage' => 'lead',
            'stage_number' => 1,
            'project_manager_id' => $lead->assigned_to,
        ]);

        $lead->update([
            'customer_id' => $validated['customer_id'] ?? $lead->customer_id,
            'converted_at' => now(),
            'converted_project_id' => $project->id,
            'stage' => 'won',
        ]);

        return $this->success([
            'lead' => $lead,
            'project' => $project,
        ], 'Lead converted to project', 201);
    }

    public function destroy(Lead $lead): JsonResponse
    {
        $lead->delete();

        return $this->success(null, 'Lead deleted');
    }
}
