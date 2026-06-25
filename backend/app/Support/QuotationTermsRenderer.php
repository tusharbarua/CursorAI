<?php

namespace App\Support;

use App\Modules\Sales\Models\Quotation;

class QuotationTermsRenderer
{
    /**
     * Replace proposal placeholders in plain text.
     */
    public function render(?string $text, Quotation $quotation): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        return $this->replacePlaceholders($text, $quotation);
    }

    /**
     * Replace proposal placeholders in HTML while preserving markup.
     */
    public function renderHtml(?string $html, Quotation $quotation): ?string
    {
        if ($html === null || $html === '') {
            return $html;
        }

        return $this->replacePlaceholders($html, $quotation);
    }

    protected function replacePlaceholders(string $text, Quotation $quotation): string
    {
        $days = QuotationValidity::normalize($quotation->validity_days);

        return str_replace(
            ['{{VALIDITY_DAYS}}', '{{validity_days}}'],
            (string) $days,
            $text
        );
    }
}
