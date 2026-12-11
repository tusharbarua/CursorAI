<?php

namespace Tests\Feature;

use App\Modules\Sales\Models\Quotation;
use App\Support\PrivateStorage;
use App\Support\QuotationVerification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class PrivateStoragePermissionsTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_issued_quotation_pdf_is_written_with_private_permission_contract(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('POSIX mode bits are not enforceable on Windows.');
        }

        $admin = $this->actingAsAdmin();
        $quotation = Quotation::create([
            'organization_id' => $admin->organization_id,
            'quotation_number' => 'ALR-SP-TEST-0001',
            'revision_number' => 1,
            'status' => 'sent',
            'is_guest_customer' => true,
            'guest_name' => 'Storage Probe',
            'currency' => 'BDT',
            'subtotal' => 100,
            'total_amount' => 100,
            'quotation_date' => now()->toDateString(),
            'created_by' => $admin->id,
        ]);

        $binary = "%PDF-1.4\n%âãÏÓ\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
        $result = QuotationVerification::storeIssuedPdf(
            $quotation,
            $binary,
            hash('sha256', 'content-checksum-fixture'),
            null
        );

        $this->assertFalse($result['reused']);
        $absolute = Storage::disk('local')->path($result['path']);
        $this->assertFileExists($absolute);
        $this->assertSame(hash('sha256', $binary), hash('sha256', (string) file_get_contents($absolute)));
        $this->assertFalse(PrivateStorage::isWorldAccessible($absolute));
        $this->assertSame(PrivateStorage::FILE_MODE, fileperms($absolute) & 0777);

        $dir = dirname($absolute);
        $this->assertFalse(PrivateStorage::isWorldAccessible($dir));
    }

    public function test_private_storage_put_never_leaves_world_readable_files(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('POSIX mode bits are not enforceable on Windows.');
        }

        $ok = PrivateStorage::put('local', 'security/probe/private-check.txt', 'secret');
        $this->assertTrue($ok);
        $absolute = Storage::disk('local')->path('security/probe/private-check.txt');
        $this->assertFalse(PrivateStorage::isWorldAccessible($absolute));
        $this->assertSame(PrivateStorage::FILE_MODE, fileperms($absolute) & 0777);
    }

    public function test_audit_command_dry_run_reports_world_accessible_without_changing_bytes(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('POSIX mode bits are not enforceable on Windows.');
        }

        $path = 'quotations/1/issued/world-readable.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 insecure');
        $absolute = Storage::disk('local')->path($path);
        chmod($absolute, 0644);
        $beforeHash = hash_file('sha256', $absolute);

        $this->artisan('storage:audit-private-permissions', [
            '--disk' => 'local',
            '--dry-run' => true,
            '--limit' => 20,
        ])->assertSuccessful();

        $this->assertSame($beforeHash, hash_file('sha256', $absolute));
        $this->assertSame(0644, fileperms($absolute) & 0777);
    }
}
