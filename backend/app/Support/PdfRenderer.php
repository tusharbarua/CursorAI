<?php

namespace App\Support;

use Barryvdh\DomPDF\PDF;

class PdfRenderer
{
    public const PAGE_WIDTH_PT = 595.28;

    public const PAGE_HEIGHT_PT = 841.89;

    public const MARGIN_TOP_PT = 100.0;

    public const MARGIN_BOTTOM_PT = 100.0;

    public const MARGIN_LEFT_PT = 58.0;

    public const MARGIN_RIGHT_PT = 58.0;

    /** ~1.39in */
    public const MARGIN_TOP_BOTTOM = '100pt';

    /** ~0.81in */
    public const MARGIN_LEFT_RIGHT = '58pt';

    /** @return array{top: float, right: float, bottom: float, left: float} Points (72pt = 1in). */
    public static function marginPoints(): array
    {
        return [
            'top' => self::MARGIN_TOP_PT,
            'right' => self::MARGIN_RIGHT_PT,
            'bottom' => self::MARGIN_BOTTOM_PT,
            'left' => self::MARGIN_LEFT_PT,
        ];
    }

    public static function contentWidthPoints(): float
    {
        return self::PAGE_WIDTH_PT - self::MARGIN_LEFT_PT - self::MARGIN_RIGHT_PT;
    }

    public static function configure(PDF $pdf): PDF
    {
        return $pdf
            ->setPaper('a4', 'portrait')
            ->setOption('defaultMediaType', 'print')
            ->setOption('isRemoteEnabled', false)
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isPhpEnabled', true)
            ->setOption('defaultFont', 'DejaVu Sans');
    }
}
