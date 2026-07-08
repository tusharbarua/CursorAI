<?php

namespace App\Modules\Projects\Services;

use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectExpenseAttachment;
use App\Modules\Projects\Models\ProjectExpenseEntry;
use App\Modules\Projects\Models\ProjectExpenseLine;
use App\Modules\Projects\Models\ProjectReceivedEntry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ProjectExpenseFileService
{
    public const STORAGE_DISK = 'local';

  private const MAX_IMAGE_EDGE = 1200;

  private const ALLOWED_MIMES = [
    'image/jpeg', 'image/png', 'image/webp', 'application/pdf',
  ];

  public function storeLineReceipt(
    Project $project,
    ProjectExpenseEntry $entry,
    ProjectExpenseLine $line,
    UploadedFile $file,
    int $uploadedBy
  ): ProjectExpenseAttachment {
    $this->assertAllowedFile($file);

    ProjectExpenseAttachment::query()
      ->where('expense_line_id', $line->id)
      ->each(fn (ProjectExpenseAttachment $old) => $old->delete());

    $directory = "project-expenses/{$project->id}/expenses/{$entry->id}/lines/{$line->id}/receipts";
    [$path, $storedName, $mime, $size] = $this->persistFile($directory, $file);

    return ProjectExpenseAttachment::create([
      'organization_id' => $project->organization_id,
      'project_id' => $project->id,
      'expense_entry_id' => $entry->id,
      'expense_line_id' => $line->id,
      'file_path' => $path,
      'stored_file_name' => $storedName,
      'original_file_name' => $file->getClientOriginalName(),
      'mime_type' => $mime,
      'file_size' => $size,
      'uploaded_by' => $uploadedBy,
    ]);
  }

  public function storeReceivedReceipt(
    Project $project,
    ProjectReceivedEntry $entry,
    UploadedFile $file,
    int $uploadedBy
  ): ProjectExpenseAttachment {
    $this->assertAllowedFile($file);

    ProjectExpenseAttachment::query()
      ->where('received_entry_id', $entry->id)
      ->each(fn (ProjectExpenseAttachment $old) => $old->delete());

    $directory = "project-expenses/{$project->id}/received/{$entry->id}/receipts";
    [$path, $storedName, $mime, $size] = $this->persistFile($directory, $file);

    return ProjectExpenseAttachment::create([
      'organization_id' => $project->organization_id,
      'project_id' => $project->id,
      'received_entry_id' => $entry->id,
      'file_path' => $path,
      'stored_file_name' => $storedName,
      'original_file_name' => $file->getClientOriginalName(),
      'mime_type' => $mime,
      'file_size' => $size,
      'uploaded_by' => $uploadedBy,
    ]);
  }

  protected function assertAllowedFile(UploadedFile $file): void
  {
    $mime = (string) $file->getMimeType();
    if (! in_array($mime, self::ALLOWED_MIMES, true)) {
      throw new InvalidArgumentException('Unsupported file type. Allowed: JPG, PNG, WEBP, PDF.');
    }
  }

  /** @return array{0: string, 1: string, 2: string, 3: int} */
  protected function persistFile(string $directory, UploadedFile $file): array
  {
    $mime = (string) $file->getMimeType();

    if (str_starts_with($mime, 'image/')) {
      $compressed = $this->compressImage($file);
      if ($compressed !== null) {
        $storedName = Str::random(16).'.'.$compressed['extension'];
        $path = "{$directory}/{$storedName}";
        Storage::disk(self::STORAGE_DISK)->put($path, $compressed['data']);

        return [$path, $storedName, $compressed['mime'], strlen($compressed['data'])];
      }
    }

    $extension = $file->getClientOriginalExtension() ?: 'bin';
    $storedName = Str::random(16).'.'.$extension;
    $path = Storage::disk(self::STORAGE_DISK)->putFileAs($directory, $file, $storedName);

    return [$path, $storedName, $mime, (int) $file->getSize()];
  }

  /** @return array{data: string, mime: string, extension: string}|null */
  protected function compressImage(UploadedFile $file): ?array
  {
    $mime = (string) $file->getMimeType();
    if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
      return null;
    }

    if (! \extension_loaded('gd')) {
      return null;
    }

    $source = match ($mime) {
      'image/jpeg' => @\imagecreatefromjpeg($file->getPathname()),
      'image/png' => @\imagecreatefrompng($file->getPathname()),
      'image/webp' => \function_exists('imagecreatefromwebp')
        ? @\imagecreatefromwebp($file->getPathname())
        : false,
      default => false,
    };

    if (! $source) {
      return null;
    }

    $width = \imagesx($source);
    $height = \imagesy($source);
    $max = self::MAX_IMAGE_EDGE;

    if ($width > $max || $height > $max) {
      $ratio = min($max / $width, $max / $height);
      $targetW = (int) round($width * $ratio);
      $targetH = (int) round($height * $ratio);
      $target = \imagecreatetruecolor($targetW, $targetH);
      if ($mime === 'image/png' || $mime === 'image/webp') {
        \imagealphablending($target, false);
        \imagesavealpha($target, true);
      }
      \imagecopyresampled($target, $source, 0, 0, 0, 0, $targetW, $targetH, $width, $height);
      \imagedestroy($source);
      $source = $target;
    }

    ob_start();
    if (\function_exists('imagewebp')) {
      \imagewebp($source, null, 78);
      $outputMime = 'image/webp';
      $extension = 'webp';
    } else {
      \imagejpeg($source, null, 82);
      $outputMime = 'image/jpeg';
      $extension = 'jpg';
    }
    $data = ob_get_clean();
    \imagedestroy($source);

    if (! $data) {
      return null;
    }

    return [
      'data' => $data,
      'mime' => $outputMime,
      'extension' => $extension,
    ];
  }
}
