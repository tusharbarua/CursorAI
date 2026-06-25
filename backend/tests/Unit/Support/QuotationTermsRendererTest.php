<?php

namespace Tests\Unit\Support;

use App\Modules\Sales\Models\Quotation;
use App\Support\QuotationTermsRenderer;
use Tests\TestCase;

class QuotationTermsRendererTest extends TestCase
{
    public function test_replaces_validity_days_placeholder(): void
    {
        $renderer = new QuotationTermsRenderer;
        $quotation = new Quotation(['validity_days' => 45]);

        $result = $renderer->render(
            'This proposal is valid for {{VALIDITY_DAYS}} days from issue.',
            $quotation
        );

        $this->assertSame('This proposal is valid for 45 days from issue.', $result);
    }

    public function test_defaults_validity_days_when_missing(): void
    {
        $renderer = new QuotationTermsRenderer;
        $quotation = new Quotation;

        $result = $renderer->render('Valid for {{VALIDITY_DAYS}} days.', $quotation);

        $this->assertSame('Valid for 30 days.', $result);
    }
}
