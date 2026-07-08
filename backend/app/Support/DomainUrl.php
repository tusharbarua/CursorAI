<?php

namespace App\Support;

class DomainUrl
{
    public static function erpBaseUrl(): string
    {
        return rtrim((string) config('app.url', 'https://erp.alektraepc.com'), '/');
    }

    public static function publicWebsite(): string
    {
        return trim((string) config('app.public_website', 'alektraepc.com'));
    }

    public static function erpPath(string $path): string
    {
        $normalized = ltrim($path, '/');

        return self::erpBaseUrl().'/'.$normalized;
    }
}
