<?php

namespace Tests\Feature;

use App\Modules\Documents\Models\Document;
use App\Modules\Projects\Models\Project;
use App\Modules\Sales\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class DocumentSecurityTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_download_returns_signed_url_not_direct_stream(): void
    {
        $org = $this->seedPermissions();
        $user = $this->actingAsAdmin($org);
        Storage::fake('documents');

        $customer = Customer::create([
            'organization_id' => $org->id,
            'code' => 'CUST-DOC-001',
            'name' => 'Doc Customer',
            'customer_type' => 'residential',
            'phone' => '+8801711111111',
            'status' => 'active',
            'is_active' => true,
        ]);

        $project = Project::create([
            'organization_id' => $org->id,
            'project_code' => 'PRJ-DOC-001',
            'name' => 'Doc Project',
            'customer_id' => $customer->id,
            'project_type' => 'on_grid',
            'status' => 'active',
            'current_stage' => 'design',
            'stage_number' => 4,
            'capacity_kw' => 5,
            'contract_value' => 450000,
            'district' => 'Dhaka',
            'site_address' => 'Dhaka',
            'project_manager_id' => $user->id,
        ]);

        $document = Document::create([
            'organization_id' => $org->id,
            'project_id' => $project->id,
            'name' => 'Test Drawing',
            'original_filename' => 'drawing.pdf',
            'disk' => 'documents',
            'path' => "{$org->id}/projects/{$project->id}/drawing.pdf",
            'mime_type' => 'application/pdf',
            'size_bytes' => 100,
            'hash' => hash('sha256', 'test'),
            'current_version' => 1,
            'category' => 'engineering',
            'visibility' => 'team',
            'uploaded_by' => $user->id,
        ]);
        Storage::disk('documents')->put($document->path, 'test');

        $response = $this->getJson("/api/v1/projects/{$project->id}/documents/{$document->id}/download");

        $response->assertOk()
            ->assertJsonStructure(['data' => ['url', 'expires_at', 'filename']]);

        $this->assertStringContainsString('signature=', $response->json('data.url'));
    }

    public function test_signed_download_route_requires_valid_signature(): void
    {
        $org = $this->seedPermissions();

        $document = Document::create([
            'organization_id' => $org->id,
            'project_id' => null,
            'name' => 'Signed Doc',
            'original_filename' => 'signed.pdf',
            'disk' => 'documents',
            'path' => "{$org->id}/signed.pdf",
            'mime_type' => 'application/pdf',
            'size_bytes' => 100,
            'hash' => hash('sha256', 'signed'),
            'current_version' => 1,
            'visibility' => 'team',
            'uploaded_by' => null,
        ]);

        $this->get("/api/v1/documents/{$document->id}/signed-download?signature=invalid")
            ->assertForbidden();
    }
}
