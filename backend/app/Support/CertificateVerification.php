<?php

namespace App\Support;

class CertificateVerification
{
    public static function url(string $certificateNumber): string
    {
        $base = rtrim(
            (string) config('app.certificate_verification_url_base', 'https://erp.alektraepc.com/certificate/verify'),
            '/'
        );

        return "{$base}/{$certificateNumber}";
    }
}
