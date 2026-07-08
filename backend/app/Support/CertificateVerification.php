<?php

namespace App\Support;

class CertificateVerification
{
    public static function url(string $certificateNumber): string
    {
        return DomainUrl::erpPath("certificate/verify/{$certificateNumber}");
    }
}
