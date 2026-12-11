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
            $uid = (int) @fileowner($path);
            $gid = (int) @filegroup($path);
            $owner = function_exists('posix_getpwuid') ? (posix_getpwuid($uid)['name'] ?? (string) $uid) : (string) $uid;
            $group = function_exists('posix_getgrgid') ? (posix_getgrgid($gid)['name'] ?? (string) $gid) : (string) $gid;
            $proposed = $item->isDir() ? sprintf('%04o', PrivateStorage::DIR_MODE) : sprintf('%04o', PrivateStorage::FILE_MODE);
            $size = $item->isFile() ? (int) $item->getSize() : 0;
            $sha256 = ($item->isFile() && is_readable($path)) ? (string) hash_file('sha256', $path) : '';
            $row = [
                'path' => $this->redactPath($root, $path),
                'absolute' => $path,
                'type' => $item->isDir() ? 'dir' : 'file',
                'mode' => $mode,
                'uid' => $uid,
                'gid' => $gid,
                'owner' => $owner,
                'group' => $group,
                'size' => $size,
                'sha256' => $sha256,
                'proposed' => $proposed,
                'reason' => 'world-accessible bits set; storage guard requires private 0640/0750',
            ];

            if ($item->isDir()) {
                $dirHits[] = $row;
            } else {
                $fileHits[] = $row;
            }

            if ($remediate) {
                $ok = @chmod($path, $item->isDir() ? PrivateStorage::DIR_MODE : PrivateStorage::FILE_MODE);
                if ($ok === false) {
                    $this->error('chmod_failed path='.$row['path'].' mode='.$mode);
                }
            }
        }

        $this->info('Private storage permission audit');
        $this->line('disk='.$diskName.' root='.$root);
        $this->line('mode='.($remediate ? 'REMEDIATE' : 'DRY-RUN'));
        $this->line('world_accessible_files='.count($fileHits));
        $this->line('world_accessible_dirs='.count($dirHits));
        $this->line('total_offenders='.(count($fileHits) + count($dirHits)));

        $printed = 0;
        foreach (array_merge($dirHits, $fileHits) as $row) {
            if ($printed >= $limit) {
                $this->line('... output truncated; raise --limit to print more (counts above remain complete)');
                break;
            }
            $this->line(sprintf(
                '%s mode=%s uid=%d gid=%d owner=%s group=%s size=%d sha256=%s proposed=%s reason=%s path=%s',
                $row['type'],
                $row['mode'],
                $row['uid'],
                $row['gid'],
                $row['owner'],
                $row['group'],
                $row['size'],
                $row['sha256'] !== '' ? $row['sha256'] : '-',
                $row['proposed'],
                $row['reason'],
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
