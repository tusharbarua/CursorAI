<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Employee;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class HrEmployeeFileService
{
    public const STORAGE_DISK = 'local';

    public function storePhoto(Employee $employee, UploadedFile $photo): array
    {
        $this->assertImageMime($photo->getMimeType() ?: '');

        $slug = Str::slug($employee->employee_code ?: "employee-{$employee->id}");
        $directory = "hr/employees/{$slug}/photo";
        $filename = 'profile.webp';
        $path = "{$directory}/{$filename}";

        $binary = $this->toOptimizedWebp($photo);
        Storage::disk(self::STORAGE_DISK)->put($path, $binary);

        return [
            'photo_path' => $path,
            'photo_mime_type' => 'image/webp',
            'photo_size' => strlen($binary),
        ];
    }

    public function storeDocument(Employee $employee, UploadedFile $file, string $documentType, int $version): array
    {
        $slug = Str::slug($employee->employee_code ?: "employee-{$employee->id}");
        $type = Str::slug($documentType, '_');
        $directory = "hr/employees/{$slug}/documents/{$type}";
        $storedName = "v{$version}_" . Str::random(10) . '.' . $file->getClientOriginalExtension();
        $path = "{$directory}/{$storedName}";

        Storage::disk(self::STORAGE_DISK)->putFileAs($directory, $file, $storedName);

        return [
            'file_path' => $path,
            'stored_file_name' => $storedName,
            'original_file_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
        ];
    }

    protected function assertImageMime(string $mime): void
    {
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new InvalidArgumentException('Unsupported image format. Allowed: JPG, JPEG, PNG, WEBP.');
        }
    }

    protected function toOptimizedWebp(UploadedFile $photo): string
    {
        $source = match ($photo->getMimeType()) {
            'image/jpeg' => imagecreatefromjpeg($photo->getPathname()),
            'image/png' => imagecreatefrompng($photo->getPathname()),
            'image/webp' => imagecreatefromwebp($photo->getPathname()),
            default => null,
        };

        if (! $source) {
            throw new InvalidArgumentException('Failed to process uploaded image.');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $max = 400;
        $scale = min(1, $max / max($width, $height));
        $targetW = max(1, (int) round($width * $scale));
        $targetH = max(1, (int) round($height * $scale));

        $target = imagecreatetruecolor($targetW, $targetH);
        imagealphablending($target, true);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetW, $targetH, $width, $height);

        ob_start();
        imagewebp($target, null, 75);
        $binary = (string) ob_get_clean();

        imagedestroy($source);
        imagedestroy($target);

        return $binary;
    }
}
