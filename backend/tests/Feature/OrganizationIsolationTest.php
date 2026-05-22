<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Organization;
use App\Modules\Sales\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class OrganizationIsolationTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_user_cannot_read_customer_from_another_organization(): void
    {
        $orgA = $this->seedPermissions();
        $orgB = Organization::create([
            'name' => 'Other Org',
            'slug' => 'other-org-'.uniqid(),
            'currency' => 'BDT',
            'country' => 'BD',
        ]);

        app()->instance('current_organization_id', $orgB->id);

        $foreignCustomer = Customer::create([
            'organization_id' => $orgB->id,
            'code' => 'CUST-99999',
            'name' => 'Foreign Customer',
            'customer_type' => 'commercial',
            'phone' => '+8801711111111',
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->actingAsAdmin($orgA);

        $response = $this->getJson("/api/v1/sales/customers/{$foreignCustomer->id}");

        $response->assertNotFound();
    }
}
