<?php

namespace Tests\Feature;

use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class ErpLifecycleTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_core_sales_project_document_flow(): void
    {
        $org = $this->seedPermissions();
        $user = $this->actingAsAdmin($org);

        $leadResponse = $this->postJson('/api/v1/sales/leads', [
            'contact_name' => 'Lifecycle Lead',
            'phone' => '+8801712345678',
            'stage' => 'new',
            'project_type' => 'on_grid',
            'estimated_capacity_kw' => 5,
            'estimated_value' => 450000,
            'district' => 'Dhaka',
        ]);
        $leadResponse->assertCreated();
        $leadId = $leadResponse->json('data.id');

        $customer = Customer::create([
            'organization_id' => $org->id,
            'code' => 'CUST-LC-001',
            'name' => 'Lifecycle Customer',
            'customer_type' => 'residential',
            'phone' => '+8801712345678',
            'status' => 'active',
            'is_active' => true,
        ]);

        $convertResponse = $this->postJson("/api/v1/sales/leads/{$leadId}/convert", [
            'customer_id' => $customer->id,
        ]);
        $convertResponse->assertOk();

        $projectResponse = $this->postJson('/api/v1/projects', [
            'name' => 'Lifecycle Project',
            'customer_id' => $customer->id,
            'lead_id' => $leadId,
            'project_type' => 'on_grid',
            'capacity_kw' => 5,
            'contract_value' => 450000,
            'district' => 'Dhaka',
            'site_address' => 'Dhaka',
            'project_manager_id' => $user->id,
        ]);
        $projectResponse->assertCreated();
        $projectId = $projectResponse->json('data.id');

        $healthResponse = $this->getJson('/api/v1/health/queue');
        $healthResponse->assertOk()
            ->assertJsonPath('success', true);

        $storageResponse = $this->getJson('/api/v1/system/storage');
        $storageResponse->assertOk()
            ->assertJsonStructure(['data' => ['quota_bytes', 'used_bytes', 'remaining_bytes']]);

        $this->getJson("/api/v1/projects/{$projectId}/checklists/net-metering")
            ->assertOk();

        Lead::query()->findOrFail($leadId);
        $this->assertNotNull($projectId);
    }
}
