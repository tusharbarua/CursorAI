<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * Ensures version-controlled quotation PDF assets exist on the persistent storage volume.
 */
class QuotationDefaultAssets
{
    public const LOGO_RELATIVE = 'quotation-templates/default/alektra-logo.png';

    public const COVER_RELATIVE = 'quotation-templates/default/proposal-cover.png';

    /** Bundled in the Docker image outside the storage/app volume mount. */
    public const BUNDLED_DIR = '/opt/alektra/quotation-defaults';

    /**
     * @return list<string> Relative paths under storage/app/public that were ensured.
     */
    public static function ensureOnPublicDisk(): array
    {
        $ensured = [];
        $publicRoot = storage_path('app/public');

        foreach ([self::LOGO_RELATIVE, self::COVER_RELATIVE] as $relative) {
            $target = $publicRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (is_file($target)) {
                continue;
            }

            File::ensureDirectoryExists(dirname($target));
            $basename = basename($relative);
            $sources = [
                self::BUNDLED_DIR . '/' . $basename,
                base_path('storage/app/public/' . $relative),
                base_path('resources/quotation-defaults/' . $basename),
            ];

            foreach ($sources as $source) {
                if (is_file($source)) {
                    File::copy($source, $target);
                    $ensured[] = $relative;
                    break;
                }
            }
        }

        return $ensured;
    }
}
