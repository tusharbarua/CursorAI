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

        $config = \HTMLPurifier_Config::createDefault();
        $config->set(
            'HTML.Allowed',
            'p,br,b,strong,i,em,u,s,ul,ol,li,table,thead,tbody,tfoot,tr,th[colspan|rowspan],td[colspan|rowspan],div,span,h1,h2,h3,h4,blockquote'
        );
        $config->set('URI.DisableExternalResources', true);
        $config->set('URI.DisableResources', true);
        $config->set('Cache.SerializerPath', storage_path('framework/cache/data'));

        $purifier = new \HTMLPurifier($config);

        return $purifier->purify($this->replacePlaceholders($html, $quotation));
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
