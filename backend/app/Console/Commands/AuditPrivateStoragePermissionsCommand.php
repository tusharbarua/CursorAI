<?php

namespace App\Console\Commands;

use App\Support\PrivateStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Read-only (default) audit of world-accessible private storage paths.
 * Optional --remediate applies permission-only chmod; never alters file contents.
 */
class AuditPrivateStoragePermissionsCommand extends Command
{
    protected $signature = 'storage:audit-private-permissions
                            {--disk=local : Filesystem disk whose root is audited}
                            {--remediate : Apply chmod 0640/0750 to offending paths}
                            {--dry-run : Force report-only mode even with --remediate}
                            {--limit=200 : Max paths to print (counts still include all)}';

    protected $description = 'Audit (and optionally remediate) world-accessible private storage permissions';

    public function handle(): int
    {
        $diskName = (string) $this->option('disk');
        $disk = Storage::disk($diskName);
        $root = realpath($disk->path(''));
        if ($root === false || ! is_dir($root)) {
            $this->error("Disk [{$diskName}] root is missing.");

            return self::FAILURE;
        }

        $remediate = (bool) $this->option('remediate') && ! (bool) $this->option('dry-run');
        $limit = max(1, (int) $this->option('limit'));

        $fileHits = [];
        $dirHits = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            $path = $item->getPathname();
            if (! is_string($path) || $path === '') {
                continue;
            }
            // Do not follow symlinks outside the disk root.
            if ($item->isLink()) {
                continue;
            }

            $perms = @fileperms($path);
            if ($perms === false || ($perms & 0007) === 0) {
                continue;
            }

            $mode = sprintf('%04o', $perms & 0777);
            $owner = function_exists('posix_getpwuid') ? (posix_getpwuid((int) fileowner($path))['name'] ?? (string) fileowner($path)) : (string) @fileowner($path);
            $group = function_exists('posix_getgrgid') ? (posix_getgrgid((int) filegroup($path))['name'] ?? (string) filegroup($path)) : (string) @filegroup($path);
            $proposed = $item->isDir() ? sprintf('%04o', PrivateStorage::DIR_MODE) : sprintf('%04o', PrivateStorage::FILE_MODE);
            $row = [
                'path' => $this->redactPath($root, $path),
                'type' => $item->isDir() ? 'dir' : 'file',
                'mode' => $mode,
                'owner' => $owner,
                'group' => $group,
                'proposed' => $proposed,
            ];

            if ($item->isDir()) {
                $dirHits[] = $row;
            } else {
                $fileHits[] = $row;
            }

            if ($remediate) {
                @chmod($path, $item->isDir() ? PrivateStorage::DIR_MODE : PrivateStorage::FILE_MODE);
            }
        }

        $this->info('Private storage permission audit');
        $this->line('disk='.$diskName.' root='.$root);
        $this->line('mode='.($remediate ? 'REMEDIATE' : 'DRY-RUN'));
        $this->line('world_accessible_files='.count($fileHits));
        $this->line('world_accessible_dirs='.count($dirHits));

        $printed = 0;
        foreach (array_merge($dirHits, $fileHits) as $row) {
            if ($printed >= $limit) {
                $this->line('... output truncated; raise --limit to print more');
                break;
            }
            $this->line(sprintf(
                '%s mode=%s owner=%s group=%s proposed=%s path=%s',
                $row['type'],
                $row['mode'],
                $row['owner'],
                $row['group'],
                $row['proposed'],
                $row['path']
            ));
            $printed++;
        }

        if ($remediate) {
            $this->warn('Remediation applied permission-only chmod. Re-run without --remediate to verify zero findings.');
        } else {
            $this->comment('No changes applied. Re-run with --remediate after backup/authorization to chmod offenders.');
        }

        return self::SUCCESS;
    }

    protected function redactPath(string $root, string $absolute): string
    {
        $relative = str_replace('\\', '/', substr($absolute, strlen($root)));
        $relative = ltrim($relative, '/');

        // Keep category breadcrumbs; redact long document filenames beyond category.
        if (preg_match('#^(quotations/\d+/(?:issued|draft|archive)/)(.+)$#', $relative, $m)) {
            return $m[1].'[redacted-filename]';
        }
        if (preg_match('#^(hr/employees/[^/]+/(?:photo|documents)(?:/[^/]+)?/)(.+)$#', $relative, $m)) {
            return $m[1].'[redacted-filename]';
        }

        return $relative;
    }
}
