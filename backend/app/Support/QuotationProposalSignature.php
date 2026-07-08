<?php

namespace App\Support;

use App\Modules\Sales\Models\QuotationTemplate;

class QuotationProposalSignature
{
    public const DEFAULT_COMPANY_NAME = 'ALEKTRA RENEWABLE LTD.';

    public const DEFAULT_DESIGNATION = 'Authorized Signatory';

    public const DEFAULT_DEPARTMENT = 'Sales & Business Development';

    public const MIN_WIDTH_PX = 120;

    public const MIN_HEIGHT_PX = 40;

    /**
     * @return array{
     *     companyName: string,
     *     name: string,
     *     designation: string,
     *     phone: string,
     *     email: string,
     *     website: string,
     *     department: string,
     *     imagePath: ?string
     * }
     */
    public static function resolve(?QuotationTemplate $template = null): array
    {
        $styling = $template?->styling ?? [];
        $relativePath = $styling['proposal_signature_image_path'] ?? null;

        return [
            'companyName' => trim((string) ($styling['proposal_signature_company_name'] ?? self::DEFAULT_COMPANY_NAME))
                ?: self::DEFAULT_COMPANY_NAME,
            'name' => trim((string) ($styling['proposal_signature_name'] ?? '')),
            'designation' => trim((string) ($styling['proposal_signature_designation'] ?? self::DEFAULT_DESIGNATION))
                ?: self::DEFAULT_DESIGNATION,
            'phone' => trim((string) ($styling['proposal_signature_phone'] ?? '')),
            'email' => trim((string) ($styling['proposal_signature_email'] ?? '')),
            'website' => trim((string) ($styling['proposal_signature_website'] ?? DomainUrl::publicWebsite())),
            'department' => trim((string) ($styling['proposal_signature_department'] ?? self::DEFAULT_DEPARTMENT))
                ?: self::DEFAULT_DEPARTMENT,
            'imagePath' => PdfImage::resolvePublicStoragePath($relativePath),
        ];
    }
}
