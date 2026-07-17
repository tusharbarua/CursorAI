<?php

namespace Tests\Unit;

use App\Modules\Sales\Models\Quotation;
use App\Support\QuotationTermsRenderer;
use App\Support\QuotationTermsSnapshot;
use App\Support\QuotationVerification;
use PHPUnit\Framework\TestCase;

class QuotationVerificationSupportTest extends TestCase
{
    public function test_revision_is_parsed_from_issued_path(): void
    {
        $this->assertSame(3, QuotationVerification::revisionFromIssuedPath('quotations/1/issued/QT-001-rev3.pdf'));
        $this->assertNull(QuotationVerification::revisionFromIssuedPath('quotations/1/issued/QT-001.pdf'));
    }

    public function test_terms_snapshot_for_pdf_respects_include_flag(): void
    {
        $quotation = new Quotation;
        $quotation->validity_days = 30;

        $disabled = QuotationTermsSnapshot::forPdf([
            'include_in_pdf' => false,
            'intro' => 'Should not appear',
            'clauses' => [
                ['title' => 'A', 'content' => 'B', 'sort_order' => 0, 'is_enabled' => true],
            ],
        ], $quotation, new QuotationTermsRenderer);

        $this->assertFalse($disabled['include_in_pdf']);
        $this->assertSame([], $disabled['clauses']);
    }

    public function test_terms_snapshot_filters_disabled_clauses_and_sorts(): void
    {
        $quotation = new Quotation;
        $quotation->validity_days = 15;

        $rendered = QuotationTermsSnapshot::forPdf([
            'include_in_pdf' => true,
            'intro' => 'Valid for {{VALIDITY_DAYS}} days',
            'clauses' => [
                ['title' => 'Second', 'content' => 'B', 'sort_order' => 2, 'is_enabled' => true],
                ['title' => 'Hidden', 'content' => 'X', 'sort_order' => 1, 'is_enabled' => false],
                ['title' => 'First', 'content' => 'A', 'sort_order' => 0, 'is_enabled' => true],
            ],
        ], $quotation, new QuotationTermsRenderer);

        $this->assertTrue($rendered['include_in_pdf']);
        $this->assertSame('Valid for 15 days', $rendered['intro']);
        $this->assertCount(2, $rendered['clauses']);
        $this->assertSame('First', $rendered['clauses'][0]['title']);
        $this->assertSame('Second', $rendered['clauses'][1]['title']);
    }
}
