<?php

namespace App\Support;

class PdfImage
{
    /** @var list<string> */
    public const SUPPORTED_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif'];

    public static function resolvePublicStoragePath(?string $relativePath, ?string $fallbackRelative = null): ?string
    {
        foreach (array_filter([$relativePath, $fallbackRelative]) as $path) {
            $relative = ltrim($path, '/');
            $publicStoragePath = public_path('storage/' . $relative);
            if (self::isDomPdfSupported($publicStoragePath)) {
                return $publicStoragePath;
            }

            $storagePath = storage_path('app/public/' . $relative);
            if (self::isDomPdfSupported($storagePath)) {
                return $storagePath;
            }
        }

        return null;
    }

    public static function isDomPdfSupported(string $absolutePath): bool
    {
        if (! is_file($absolutePath)) {
            return false;
        }

        $extension = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));

        if ($extension === 'webp') {
            return function_exists('imagecreatefromwebp');
        }

        return in_array($extension, self::SUPPORTED_EXTENSIONS, true);
    }
}
