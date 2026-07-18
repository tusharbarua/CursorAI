<?php

namespace Tests\Feature;

use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\QuotationIssuedArchive;
use App\Modules\Sales\Models\QuotationLine;
use App\Modules\Sales\Services\QuotationPdfService;
use App\Support\QuotationVerification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class QuotationIssuedVersionIdempotencyTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_content_checksum_is_stable_across_touches_and_excludes_updated_at(): void
    {
        [, , $quotation] = $this->seedIssuedQuotation();
        $pdf = app(QuotationPdfService::class);

        $first = $pdf->contentChecksum($quotation);
        $quotation->touch();
        $quotation->refresh();
        $second = $pdf->contentChecksum($quotation);

        $this->assertSame($first, $second);
        $this->assertSame(64, strlen($first));
    }

    public function test_repeated_download_does_not_create_archives_or_rotate_token(): void
    {
        [, $admin, $quotation] = $this->seedIssuedQuotation();
        $token = $quotation->verification_token;
        $checksum = $quotation->content_checksum;
        $hash = $quotation->issued_pdf_hash;

        for ($i = 0; $i < 5; $i++) {
            $this->get("/api/v1/sales/quotations/{$quotation->id}/pdf")->assertOk();
            $quotation->refresh();
            $this->assertSame($token, $quotation->verification_token);
            $this->assertSame($checksum, $quotation->content_checksum);
            $this->assertSame($hash, $quotation->issued_pdf_hash);
            $this->assertSame(0, QuotationIssuedArchive::query()->where('quotation_id', $quotation->id)->count());
        }
    }

    public function test_repeated_preview_does_not_mutate_issued_version(): void
    {
        [, , $quotation] = $this->seedIssuedQuotation();
        $token = $quotation->verification_token;
        $archivesBefore = QuotationIssuedArchive::query()->where('quotation_id', $quotation->id)->count();

        for ($i = 0; $i < 5; $i++) {
            $this->get("/api/v1/sales/quotations/{$quotation->id}/preview")->assertOk();
        }

        $quotation->refresh();
        $this->assertSame($token, $quotation->verification_token);
        $this->assertSame(
            $archivesBefore,
            QuotationIssuedArchive::query()->where('quotation_id', $quotation->id)->count()
        );
    }

    public function test_public_verify_and_pdf_are_read_only(): void
    {
        [, , $quotation] = $this->seedIssuedQuotation();
        $token = $quotation->verification_token;
        $checksum = $quotation->content_checksum;

        for ($i = 0; $i < 5; $i++) {
            $this->getJson("/api/v1/public/quotations/verify/{$token}")
                ->assertOk()
                ->assertJsonPath('data.status', 'valid');
            $this->get("/api/v1/public/quotations/verify/{$token}/pdf")->assertOk();
        }

        $quotation->refresh();
        $this->assertSame($token, $quotation->verification_token);
        $this->assertSame($checksum, $quotation->content_checksum);
        $this->assertSame(0, QuotationIssuedArchive::query()->where('quotation_id', $quotation->id)->count());
    }

    public function test_issue_or_reissue_is_idempotent_for_identical_content(): void
    {
        [, , $quotation] = $this->seedQuotation();
        $pdf = app(QuotationPdfService::class);

        $pdf->issueOrReissue($quotation);
        $quotation->refresh();
        $token = $quotation->verification_token;
        $checksum = $quotation->content_checksum;
        $hash = $quotation->issued_pdf_hash;

        $pdf->issueOrReissue($quotation->fresh());
        $quotation->refresh();

        $this->assertSame($token, $quotation->verification_token);
        $this->assertSame($checksum, $quotation->content_checksum);
        $this->assertSame($hash, $quotation->issued_pdf_hash);
        $this->assertSame(0, QuotationIssuedArchive::query()->where('quotation_id', $quotation->id)->count());
    }

    public function test_edit_without_reissue_keeps_old_qr_valid(): void
    {
        [, , $quotation] = $this->seedIssuedQuotation();
        $token = $quotation->verification_token;

        $quotation->update([
            'title' => 'Changed title without reissue',
            'content_checksum' => null,
        ]);

        $this->getJson("/api/v1/public/quotations/verify/{$token}")
            ->assertOk()
            ->assertJsonPath('data.status', 'valid');

        // Plain download after edit must still serve the issued PDF (no supersede).
        $this->get("/api/v1/sales/quotations/{$quotation->id}/pdf")->assertOk();
        $quotation->refresh();
        $this->assertSame($token, $quotation->verification_token);
        $this->assertSame(0, QuotationIssuedArchive::query()->where('quotation_id', $quotation->id)->count());
    }

    public function test_explicit_reissue_query_creates_new_version_after_edit(): void
    {
        [, , $quotation] = $this->seedIssuedQuotation();
        $oldToken = $quotation->verification_token;

        $line = $quotation->lines()->first();
        $line->update(['unit_price' => ((float) $line->unit_price) + 50, 'line_total' => ((float) $line->line_total) + 50]);
        $quotation->update([
            'total_amount' => ((float) $quotation->total_amount) + 50,
            'content_checksum' => null,
        ]);

        $this->get("/api/v1/sales/quotations/{$quotation->id}/pdf?reissue=1")->assertOk();
        $quotation->refresh();

        $this->assertNotSame($oldToken, $quotation->verification_token);
        $this->assertSame(1, QuotationIssuedArchive::query()->where('quotation_id', $quotation->id)->count());
    }

    public function test_reissue_with_changed_content_supersedes_previous_token(): void
    {
        [, , $quotation] = $this->seedIssuedQuotation();
        $oldToken = $quotation->verification_token;

        $line = $quotation->lines()->first();
        $line->update(['unit_price' => ((float) $line->unit_price) + 100, 'line_total' => ((float) $line->line_total) + 100]);
        $quotation->update([
            'total_amount' => ((float) $quotation->total_amount) + 100,
            'content_checksum' => null,
        ]);

        app(QuotationPdfService::class)->issueOrReissue($quotation->fresh());
        $quotation->refresh();

        $this->assertNotSame($oldToken, $quotation->verification_token);
        $this->assertSame(1, QuotationIssuedArchive::query()->where('quotation_id', $quotation->id)->count());

        $this->getJson("/api/v1/public/quotations/verify/{$oldToken}")
            ->assertOk()
            ->assertJsonPath('data.status', 'superseded');

        $this->getJson("/api/v1/public/quotations/verify/{$quotation->verification_token}")
            ->assertOk()
            ->assertJsonPath('data.status', 'valid');
    }

    public function test_reissue_with_identical_content_reuses_version(): void
    {
        [, , $quotation] = $this->seedIssuedQuotation();
        $token = $quotation->verification_token;

        // Simulate dirty flag without real content change.
        $quotation->update(['content_checksum' => null]);
        // Restore content equality by recomputing — force issue path with same content:
        $pdf = app(QuotationPdfService::class);
        $checksum = $pdf->contentChecksum($quotation->fresh());
        $quotation->update(['content_checksum' => $checksum]);

        $pdf->issueOrReissue($quotation->fresh());
        $quotation->refresh();

        $this->assertSame($token, $quotation->verification_token);
        $this->assertSame(0, QuotationIssuedArchive::query()->where('quotation_id', $quotation->id)->count());
    }

    /**
     * @return array{0: \App\Modules\Core\Models\Organization, 1: \App\Modules\Core\Models\User, 2: Quotation}
     */
    private function seedIssuedQuotation(): array
    {
        [$org, $admin, $quotation] = $this->seedQuotation();
        app(QuotationPdfService::class)->issueOrReissue($quotation);
        $quotation->refresh();

        return [$org, $admin, $quotation];
    }

    /**
     * @return array{0: \App\Modules\Core\Models\Organization, 1: \App\Modules\Core\Models\User, 2: Quotation}
     */
    private function seedQuotation(): array
    {
        Storage::fake(QuotationVerification::issuedPdfDisk());
        $org = $this->seedPermissions();
        $admin = $this->actingAsAdmin($org);

        $customer = Customer::query()->create([
            'organization_id' => $org->id,
            'code' => 'CUST-Q-'.uniqid(),
            'name' => 'Verify Customer',
            'customer_type' => 'commercial',
            'phone' => '+8801711222333',
            'status' => 'active',
            'is_active' => true,
        ]);

        $quotation = Quotation::query()->create([
            'organization_id' => $org->id,
            'quotation_number' => 'QT-'.uniqid(),
            'customer_id' => $customer->id,
            'revision_number' => 1,
            'title' => 'Solar Quotation',
            'quotation_date' => now()->toDateString(),
            'valid_until' => now()->addDays(30)->toDateString(),
            'status' => 'sent',
            'subtotal' => 100000,
            'discount_amount' => 0,
            'vat_rate' => 0,
            'vat_amount' => 0,
            'vat_enabled' => false,
            'vat_inclusive' => false,
            'total_amount' => 100000,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        QuotationLine::query()->create([
            'organization_id' => $org->id,
            'quotation_id' => $quotation->id,
            'line_number' => 1,
            'sort_order' => 1,
            'description' => 'Panel 550W',
            'quantity' => 10,
            'unit' => 'pcs',
            'unit_price' => 10000,
            'discount_amount' => 0,
            'line_total' => 100000,
            'is_optional' => false,
        ]);

        return [$org, $admin, $quotation->fresh()];
    }
}
