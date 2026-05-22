<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class PermissionEnforcementTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_viewer_cannot_create_customers(): void
    {
        $this->actingAsRole('viewer');

        $response = $this->postJson('/api/v1/sales/customers', [
            'name' => 'Blocked Customer',
            'customer_type' => 'residential',
            'phone' => '+8801711111111',
        ]);

        $response->assertForbidden();
    }

    public function test_super_admin_can_list_customers(): void
    {
        $this->actingAsAdmin();

        $response = $this->getJson('/api/v1/sales/customers');

        $response->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_non_financial_user_cannot_access_invoices(): void
    {
        $this->actingAsRole('engineer');

        $response = $this->getJson('/api/v1/sales/invoices');

        $response->assertForbidden();
    }
}
