<?php

namespace App\Support;

use Barryvdh\DomPDF\PDF;

class PdfRenderer
{
    public const MARGIN_TOP_BOTTOM = '1.5in';

    public const MARGIN_LEFT_RIGHT = '1in';

    /** @return array{top: float, right: float, bottom: float, left: float} Points (72pt = 1in). */
    public static function marginPoints(): array
    {
        return [
            'top' => 108.0,
            'right' => 72.0,
            'bottom' => 108.0,
            'left' => 72.0,
        ];
    }

    public static function configure(PDF $pdf): PDF
    {
        return $pdf
            ->setPaper('a4', 'portrait')
            ->setOption('defaultMediaType', 'print')
            ->setOption('isRemoteEnabled', true)
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('defaultFont', 'DejaVu Sans');
    }
}
