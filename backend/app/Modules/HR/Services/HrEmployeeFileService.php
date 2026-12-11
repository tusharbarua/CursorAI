<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Employee;
use App\Support\PrivateStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Validate-and-store employee photographs without GD re-encoding.
 * JPEG/PNG/WebP originals are stored as-is with private disk permissions.
 */
class HrEmployeeFileService
{
    public const STORAGE_DISK = 'local';

    /** Max upload size in bytes (matches StoreEmployeeRequest max:5120 KiB). */
    public const MAX_BYTES = 5120 * 1024;

    /** Reject absurd pixel dimensions (decompression-bomb guard). */
    public const MAX_EDGE_PX = 8000;

    public const MAX_PIXELS = 40_000_000;

    /** @var array<string, string> */
    protected const MIME_TO_EXTENSION = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /** @var list<string> */
    protected const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    /**
     * Validate only — safe to call before User/Employee rows are created.
     *
     * @return array{mime: string, extension: string, width: int, height: int, size: int, sha256: string}
     */
    public function assertValidPhoto(UploadedFile $photo): array
    {
        if (! $photo->isValid()) {
            throw new InvalidArgumentException('Photo upload failed. Please try again with a valid image file.');
        }

        $realPath = $photo->getRealPath();
        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
            throw new InvalidArgumentException('Photo upload is missing or unreadable.');
        }

        $size = filesize($realPath);
        if ($size === false || $size <= 0) {
            throw new InvalidArgumentException('Photo file is empty.');
        }
        if ($size > self::MAX_BYTES) {
            throw new InvalidArgumentException('Photo exceeds the maximum allowed size of 5 MB.');
        }

        $bytes = file_get_contents($realPath, false, null, 0, min($size, 64));
        if ($bytes === false || $bytes === '') {
            throw new InvalidArgumentException('Photo file could not be read for validation.');
        }

        $detectedMime = $this->detectMime($realPath, $bytes);
        if (! in_array($detectedMime, self::ALLOWED_MIMES, true)) {
            throw new InvalidArgumentException('Unsupported image format. Allowed: JPG, JPEG, PNG, WEBP.');
        }

        if (! $this->magicBytesMatch($bytes, $detectedMime)) {
            throw new InvalidArgumentException('Photo content does not match a valid image signature.');
        }

        // Reject common non-image payloads even if magic matched partially.
        $lowerName = strtolower((string) $photo->getClientOriginalName());
        foreach (['.php', '.phtml', '.phar', '.svg', '.html', '.htm', '.js', '.exe', '.pdf'] as $bad) {
            if (str_ends_with($lowerName, $bad)) {
                throw new InvalidArgumentException('Photo filename is not an allowed image type.');
            }
        }

        $dimensions = $this->readDimensions($realPath, $detectedMime);
        if ($dimensions['width'] < 1 || $dimensions['height'] < 1) {
            throw new InvalidArgumentException('Photo dimensions could not be determined. The file may be corrupted.');
        }
        if ($dimensions['width'] > self::MAX_EDGE_PX || $dimensions['height'] > self::MAX_EDGE_PX) {
            throw new InvalidArgumentException('Photo dimensions exceed the maximum of '.self::MAX_EDGE_PX.'px per side.');
        }
        if (($dimensions['width'] * $dimensions['height']) > self::MAX_PIXELS) {
            throw new InvalidArgumentException('Photo resolution is too large.');
        }

        $sha256 = hash_file('sha256', $realPath);
        if (! is_string($sha256) || $sha256 === '') {
            throw new InvalidArgumentException('Photo integrity check failed.');
        }

        return [
            'mime' => $detectedMime,
            'extension' => self::MIME_TO_EXTENSION[$detectedMime],
            'width' => $dimensions['width'],
            'height' => $dimensions['height'],
            'size' => $size,
            'sha256' => $sha256,
        ];
    }

    /**
     * Store the validated original bytes (no conversion/resize/re-encode).
     *
     * @return array{photo_path: string, photo_mime_type: string, photo_size: int}
     */
    public function storePhoto(Employee $employee, UploadedFile $photo): array
    {
        $validated = $this->assertValidPhoto($photo);

        $slug = Str::slug($employee->employee_code ?: "employee-{$employee->id}");
        if ($slug === '') {
            $slug = 'employee-'.$employee->id;
        }

        $directory = "hr/employees/{$slug}/photo";
        $filename = 'profile-'.Str::lower(Str::random(16)).'.'.$validated['extension'];
        $path = "{$directory}/{$filename}";

        $binary = file_get_contents($photo->getRealPath());
        if ($binary === false || $binary === '') {
            throw new RuntimeException('Failed to read uploaded photo for storage.');
        }

        if (hash('sha256', $binary) !== $validated['sha256']) {
            throw new RuntimeException('Photo changed during upload processing.');
        }

        if (! PrivateStorage::put(self::STORAGE_DISK, $path, $binary)) {
            throw new RuntimeException('Failed to store employee photo in private storage.');
        }

        return [
            'photo_path' => $path,
            'photo_mime_type' => $validated['mime'],
            'photo_size' => $validated['size'],
        ];
    }

    public function storeDocument(Employee $employee, UploadedFile $file, string $documentType, int $version): array
    {
        $slug = Str::slug($employee->employee_code ?: "employee-{$employee->id}");
        $type = Str::slug($documentType, '_');
        $directory = "hr/employees/{$slug}/documents/{$type}";
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $extension = preg_replace('/[^a-z0-9]+/', '', $extension) ?: 'bin';
        $storedName = "v{$version}_".Str::random(10).'.'.$extension;

        $path = PrivateStorage::putFileAs(self::STORAGE_DISK, $directory, $file, $storedName);

        return [
            'file_path' => $path,
            'stored_file_name' => $storedName,
            'original_file_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
        ];
    }

    public function resolvePhotoMime(?string $storedMime, ?string $path): string
    {
        if (is_string($storedMime) && $storedMime !== '') {
            return $storedMime;
        }

        $ext = strtolower(pathinfo((string) $path, PATHINFO_EXTENSION));

        return match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };
    }

    public function deletePhotoIfExists(?string $path): void
    {
        if (! is_string($path) || $path === '') {
            return;
        }

        if (str_contains($path, '..')) {
            return;
        }

        Storage::disk(self::STORAGE_DISK)->delete($path);
    }

    protected function detectMime(string $realPath, string $headBytes): string
    {
        $finfoMime = null;
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = finfo_file($finfo, $realPath);
                finfo_close($finfo);
                if (is_string($detected) && $detected !== '') {
                    $finfoMime = strtolower($detected);
                }
            }
        }

        if ($finfoMime === 'image/jpg') {
            $finfoMime = 'image/jpeg';
        }

        if (is_string($finfoMime) && in_array($finfoMime, self::ALLOWED_MIMES, true)) {
            return $finfoMime;
        }

        // Fallback to magic bytes when finfo is unavailable or overly generic.
        if ($this->magicBytesMatch($headBytes, 'image/jpeg')) {
            return 'image/jpeg';
        }
        if ($this->magicBytesMatch($headBytes, 'image/png')) {
            return 'image/png';
        }
        if ($this->magicBytesMatch($headBytes, 'image/webp')) {
            return 'image/webp';
        }

        return is_string($finfoMime) ? $finfoMime : 'application/octet-stream';
    }

    protected function magicBytesMatch(string $bytes, string $mime): bool
    {
        return match ($mime) {
            'image/jpeg' => strlen($bytes) >= 3
                && ord($bytes[0]) === 0xFF
                && ord($bytes[1]) === 0xD8
                && ord($bytes[2]) === 0xFF,
            'image/png' => str_starts_with($bytes, "\x89PNG\r\n\x1a\n"),
            'image/webp' => strlen($bytes) >= 12
                && str_starts_with($bytes, 'RIFF')
                && substr($bytes, 8, 4) === 'WEBP',
            default => false,
        };
    }

    /**
     * @return array{width: int, height: int}
     */
    protected function readDimensions(string $realPath, string $mime): array
    {
        $info = @getimagesize($realPath);
        if (is_array($info) && isset($info[0], $info[1]) && (int) $info[0] > 0 && (int) $info[1] > 0) {
            return ['width' => (int) $info[0], 'height' => (int) $info[1]];
        }

        $binary = file_get_contents($realPath);
        if ($binary === false) {
            throw new InvalidArgumentException('Photo file could not be read for dimension validation.');
        }

        return match ($mime) {
            'image/png' => $this->pngDimensions($binary),
            'image/jpeg' => $this->jpegDimensions($binary),
            'image/webp' => $this->webpDimensions($binary),
            default => ['width' => 0, 'height' => 0],
        };
    }

    /**
     * @return array{width: int, height: int}
     */
    protected function pngDimensions(string $binary): array
    {
        if (strlen($binary) < 24 || ! str_starts_with($binary, "\x89PNG\r\n\x1a\n")) {
            return ['width' => 0, 'height' => 0];
        }

        $width = unpack('N', substr($binary, 16, 4));
        $height = unpack('N', substr($binary, 20, 4));

        return [
            'width' => (int) ($width[1] ?? 0),
            'height' => (int) ($height[1] ?? 0),
        ];
    }

    /**
     * @return array{width: int, height: int}
     */
    protected function jpegDimensions(string $binary): array
    {
        $length = strlen($binary);
        $i = 2;
        while ($i + 9 < $length) {
            if (ord($binary[$i]) !== 0xFF) {
                $i++;
                continue;
            }
            $marker = ord($binary[$i + 1]);
            if ($marker === 0xD8 || $marker === 0xD9) {
                $i += 2;
                continue;
            }
            $segmentLength = (ord($binary[$i + 2]) << 8) + ord($binary[$i + 3]);
            if ($segmentLength < 2 || $i + $segmentLength + 2 > $length) {
                break;
            }
            // SOF0..SOF3, SOF5..SOF7, SOF9..SOF11, SOF13..SOF15
            if (
                ($marker >= 0xC0 && $marker <= 0xC3)
                || ($marker >= 0xC5 && $marker <= 0xC7)
                || ($marker >= 0xC9 && $marker <= 0xCB)
                || ($marker >= 0xCD && $marker <= 0xCF)
            ) {
                $height = (ord($binary[$i + 5]) << 8) + ord($binary[$i + 6]);
                $width = (ord($binary[$i + 7]) << 8) + ord($binary[$i + 8]);

                return ['width' => $width, 'height' => $height];
            }
            $i += 2 + $segmentLength;
        }

        return ['width' => 0, 'height' => 0];
    }

    /**
     * @return array{width: int, height: int}
     */
    protected function webpDimensions(string $binary): array
    {
        if (strlen($binary) < 30 || ! str_starts_with($binary, 'RIFF') || substr($binary, 8, 4) !== 'WEBP') {
            return ['width' => 0, 'height' => 0];
        }

        $chunk = substr($binary, 12, 4);
        if ($chunk === 'VP8X' && strlen($binary) >= 30) {
            $width = 1 + (ord($binary[24]) | (ord($binary[25]) << 8) | (ord($binary[26]) << 16));
            $height = 1 + (ord($binary[27]) | (ord($binary[28]) << 8) | (ord($binary[29]) << 16));

            return ['width' => $width, 'height' => $height];
        }

        if ($chunk === 'VP8 ' && strlen($binary) >= 30) {
            $width = unpack('v', substr($binary, 26, 2))[1] & 0x3FFF;
            $height = unpack('v', substr($binary, 28, 2))[1] & 0x3FFF;

            return ['width' => $width, 'height' => $height];
        }

        if ($chunk === 'VP8L' && strlen($binary) >= 25) {
            $b0 = ord($binary[21]);
            $b1 = ord($binary[22]);
            $b2 = ord($binary[23]);
            $b3 = ord($binary[24]);
            $width = 1 + ((($b1 & 0x3F) << 8) | $b0);
            $height = 1 + ((($b3 & 0xF) << 10) | ($b2 << 2) | (($b1 & 0xC0) >> 6));

            return ['width' => $width, 'height' => $height];
        }

        return ['width' => 0, 'height' => 0];
    }
}
