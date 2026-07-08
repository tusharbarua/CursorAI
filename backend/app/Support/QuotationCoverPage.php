<?php

namespace App\Support;

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\QuotationTemplate;

class QuotationCoverPage
{
    public const BRAND_COLOR = '#065f46';

    public const DEFAULT_COVER_IMAGE = 'quotation-templates/default/proposal-cover.png';

    public const DEFAULT_PARAGRAPH_ONE = 'Dear Sir, We are pleased to present our comprehensive Solar Energy proposal for you. At ALEKTRA, we are passionate about revolutionizing the renewable energy landscape in Bangladesh and providing sustainable solutions that meet your unique energy needs. Our team of highly qualified engineers and experts have meticulously designed a solar energy system tailored specifically to optimize energy production and cost savings for your industry. Our proposal outlines the detailed project plan, including the design, engineering, procurement, and construction phases.';

    public const DEFAULT_PARAGRAPH_TWO = 'Our team has also taken into consideration all necessary electrical codes and standards, such as BNBC, NEC, CEC, and IEC, ensuring the utmost safety and compliance in all our installations. Thank you for considering ALEKTRA RENEWABLE as your trusted partner in embracing a clean and safe environment. We look forward to the possibility of working together and building a brighter, sustainable future.';

    public static function resolveVerificationUrl(Quotation $quotation, ?QuotationTemplate $template = null): string
    {
        $styling = $template?->styling ?? [];
        $verificationBase = rtrim(
            (string) ($styling['verification_url_base'] ?? config('app.quotation_verification_url_base', DomainUrl::erpPath('verify/quotation'))),
            '/'
        );

        if ($quotation->verification_code) {
            return "{$verificationBase}/{$quotation->verification_code}";
        }

        return "{$verificationBase}/{$quotation->quotation_number}";
    }

    /**
     * @return array<string, mixed>
     */
    public static function resolve(Quotation $quotation, ?QuotationTemplate $template = null): array
    {
        $styling = $template?->styling ?? [];
        $brandColor = $styling['primary_color'] ?? self::BRAND_COLOR;
        $verificationUrl = self::resolveVerificationUrl($quotation, $template);
        $qrDataUri = PdfQrCode::dataUri($verificationUrl, 120);

        $coverPath = $styling['cover_image_path'] ?? self::DEFAULT_COVER_IMAGE;
        $coverAbsolute = PdfImage::resolvePublicStoragePath($coverPath, self::DEFAULT_COVER_IMAGE);

        $signaturePath = $styling['signature_image_path'] ?? null;
        $signatureAbsolute = $signaturePath
            ? PdfImage::resolvePublicStoragePath($signaturePath)
            : null;

        $customWelcome = trim((string) ($styling['welcome_message'] ?? ''));

        return [
            'brandColor' => $brandColor,
            'clientName' => $quotation->customer?->name
                ?? $quotation->guest_name
                ?? 'Valued Customer',
            'quotationDate' => $quotation->quotation_date?->format('d M Y') ?? now()->format('d M Y'),
            'quotationReference' => $quotation->quotation_number,
            'preparedByName' => $styling['prepared_by_name'] ?? 'Fahmida Sharmin',
            'preparedByEmail' => $styling['prepared_by_email'] ?? 'contact@alektraepc.com',
            'signatureName' => $styling['signature_name'] ?? 'ENGR FAHMIDA SHARMIN',
            'signatureTitle' => $styling['signature_title'] ?? 'Assistant Engineer',
            'signatureImagePath' => $signatureAbsolute,
            'coverImagePath' => $coverAbsolute,
            'welcomeMessageHtml' => self::buildWelcomeHtml($customWelcome),
            'verificationUrl' => $verificationUrl,
            'qrUrl' => $qrDataUri,
        ];
    }

    public static function buildWelcomeHtml(string $customWelcome = ''): string
    {
        if ($customWelcome !== '') {
            return self::formatCustomWelcome($customWelcome);
        }

        return '<p>Dear Sir,<br>' . self::applyBrandHighlight(self::paragraphOneBody()) . '</p>'
            . '<p>' . self::applyBrandHighlight(self::DEFAULT_PARAGRAPH_TWO) . '</p>';
    }

    private static function paragraphOneBody(): string
    {
        return preg_replace('/^Dear Sir,\s*/i', '', self::DEFAULT_PARAGRAPH_ONE) ?? self::DEFAULT_PARAGRAPH_ONE;
    }

    public static function formatCustomWelcome(string $text): string
    {
        $chunks = preg_split("/\n\s*\n/", trim($text)) ?: [];
        $chunks = array_values(array_filter(array_map('trim', $chunks)));

        if (count($chunks) <= 1) {
            return '<p>' . self::applyBrandHighlight(str_replace(["\r\n", "\n"], ' ', $text)) . '</p>';
        }

        return collect($chunks)
            ->map(fn (string $chunk) => '<p>' . self::applyBrandHighlight(str_replace(["\r\n", "\n"], ' ', $chunk)) . '</p>')
            ->implode('');
    }

    /** @deprecated Use buildWelcomeHtml() */
    public static function formatBrandText(string $text): string
    {
        return nl2br(self::applyBrandHighlight($text), false);
    }

    public static function applyBrandHighlight(string $text): string
    {
        $escaped = e($text);

        $escaped = preg_replace(
            '/\bALEKTRA RENEWABLE\b/i',
            '<span class="brand-highlight">ALEKTRA RENEWABLE</span>',
            $escaped
        ) ?? $escaped;

        return preg_replace(
            '/\bALEKTRA\b/i',
            '<span class="brand-highlight">ALEKTRA</span>',
            $escaped
        ) ?? $escaped;
    }
}
