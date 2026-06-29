<?php

namespace App\Modules\Projects\Services;

use App\Modules\Projects\Models\ProjectExpenseAttachment;
use App\Modules\Projects\Models\ProjectExpenseEntry;
use App\Modules\Projects\Models\ProjectReceivedEntry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProjectExpenseFileService
{
    public const STORAGE_DISK = 'local';

    public function storeExpenseAttachment(ProjectExpenseEntry $entry, UploadedFile $file, int $uploadedBy): ProjectExpenseAttachment
    {
        $path = $this->storeFile($entry->project_id, 'expenses', $entry->id, $file);

        return ProjectExpenseAttachment::create([
            'organization_id' => $entry->organization_id,
            'expense_entry_id' => $entry->id,
            'file_path' => $path,
            'original_file_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'uploaded_by' => $uploadedBy,
        ]);
    }

    public function storeReceivedAttachment(ProjectReceivedEntry $entry, UploadedFile $file, int $uploadedBy): ProjectExpenseAttachment
    {
        $path = $this->storeFile($entry->project_id, 'received', $entry->id, $file);

        return ProjectExpenseAttachment::create([
            'organization_id' => $entry->organization_id,
            'received_entry_id' => $entry->id,
            'file_path' => $path,
            'original_file_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'uploaded_by' => $uploadedBy,
        ]);
    }

    protected function storeFile(int $projectId, string $folder, int $entryId, UploadedFile $file): string
    {
        $directory = "project-expenses/{$projectId}/{$folder}/{$entryId}";
        $extension = $file->getClientOriginalExtension() ?: 'bin';
        $name = Str::random(12).'.'.$extension;

        if (str_starts_with((string) $file->getMimeType(), 'image/')) {
            $compressed = $this->compressImage($file);
            if ($compressed !== null) {
                $name = Str::random(12).'.webp';
                Storage::disk(self::STORAGE_DISK)->put("{$directory}/{$name}", $compressed);

                return "{$directory}/{$name}";
            }
        }

        Storage::disk(self::STORAGE_DISK)->putFileAs($directory, $file, $name);

        return "{$directory}/{$name}";
    }

    protected function compressImage(UploadedFile $file): ?string
    {
        $mime = $file->getMimeType();
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return null;
        }

        $source = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($file->getPathname()),
            'image/png' => @imagecreatefrompng($file->getPathname()),
            'image/webp' => @imagecreatefromwebp($file->getPathname()),
            default => false,
        };

        if (! $source) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $max = 1600;
        if ($width > $max || $height > $max) {
            $ratio = min($max / $width, $max / $height);
            $targetW = (int) round($width * $ratio);
            $targetH = (int) round($height * $ratio);
            $target = imagecreatetruecolor($targetW, $targetH);
            imagecopyresampled($target, $source, 0, 0, 0, 0, $targetW, $targetH, $width, $height);
            imagedestroy($source);
            $source = $target;
        }

        ob_start();
        imagewebp($source, null, 75);
        $data = ob_get_clean();
        imagedestroy($source);

        return $data ?: null;
    }
}
