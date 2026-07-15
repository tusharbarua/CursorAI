<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class BackupDocumentsCommand extends Command
{
    protected $signature = 'backup:documents {--disk=documents : Filesystem disk} {--path= : Output directory}';

    protected $description = 'Create a versioned archive of document storage';

    public function handle(): int
    {
        $diskName = (string) $this->option('disk');
        $directory = $this->option('path') ?: storage_path('app/backups/documents');
        $filename = 'documents_'.now()->format('Y-m-d_His').'.zip';
        $path = rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$filename;

        if (config("filesystems.disks.{$diskName}.driver") !== 'local') {
            $this->error(
                "Disk [{$diskName}] is not local. Use object-storage versioning/replication instead of a container archive."
            );

            return self::FAILURE;
        }

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $disk = Storage::disk($diskName);
        $root = $disk->path('');

        if (! is_dir($root)) {
            $this->error("Document root not found for disk [{$diskName}].");

            return self::FAILURE;
        }

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->error('Unable to create document backup archive.');

            return self::FAILURE;
        }

        $this->addDirectoryToZip($zip, $root, $root);
        $zip->close();

        $this->info("Document backup created: {$path}");

        return self::SUCCESS;
    }

    protected function addDirectoryToZip(ZipArchive $zip, string $basePath, string $currentPath): void
    {
        $items = scandir($currentPath) ?: [];

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $fullPath = $currentPath.DIRECTORY_SEPARATOR.$item;
            $localName = ltrim(str_replace($basePath, '', $fullPath), DIRECTORY_SEPARATOR);

            if (is_dir($fullPath)) {
                $this->addDirectoryToZip($zip, $basePath, $fullPath);
            } else {
                $zip->addFile($fullPath, $localName);
            }
        }
    }
}
