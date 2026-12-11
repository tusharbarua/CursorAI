<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Writes private disk objects with the storage-guard permission contract:
 * files 0640, directories 0750 (owner/group only; never world-accessible).
 */
class PrivateStorage
{
    public const FILE_MODE = 0640;

    public const DIR_MODE = 0750;

    public static function disk(string $name = 'local'): Filesystem
    {
        return Storage::disk($name);
    }

    public static function put(string $disk, string $path, string $contents): bool
    {
        $filesystem = self::disk($disk);
        self::ensureDirectory($filesystem, dirname($path));

        if (! $filesystem->put($path, $contents)) {
            return false;
        }

        self::securePath($filesystem, $path, isDirectory: false);

        return true;
    }

    public static function putFileAs(string $disk, string $directory, UploadedFile $file, string $name): string
    {
        $filesystem = self::disk($disk);
        $directory = trim($directory, '/');
        self::ensureDirectory($filesystem, $directory === '' ? '.' : $directory);

        $stored = $filesystem->putFileAs($directory === '' ? '/' : $directory, $file, $name);
        if ($stored === false) {
            throw new RuntimeException('Failed to store private file.');
        }

        self::securePath($filesystem, $stored, isDirectory: false);

        return $stored;
    }

    public static function ensureDirectory(Filesystem $filesystem, string $directory): void
    {
        $directory = trim(str_replace('\\', '/', $directory), '/');
        if ($directory === '' || $directory === '.') {
            return;
        }

        $parts = explode('/', $directory);
        $current = '';
        foreach ($parts as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if (str_contains($part, '..')) {
                throw new RuntimeException('Invalid private storage directory path.');
            }
            $current = $current === '' ? $part : "{$current}/{$part}";
            if (! $filesystem->exists($current)) {
                $filesystem->makeDirectory($current);
            }
            self::securePath($filesystem, $current, isDirectory: true);
        }
    }

    public static function securePath(Filesystem $filesystem, string $relativePath, bool $isDirectory): void
    {
        $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($relativePath === '' || str_contains($relativePath, '..')) {
            return;
        }

        try {
            $absolute = $filesystem->path($relativePath);
        } catch (\Throwable) {
            return;
        }

        if (! file_exists($absolute)) {
            return;
        }

        $mode = $isDirectory || is_dir($absolute) ? self::DIR_MODE : self::FILE_MODE;
        @chmod($absolute, $mode);

        // Walk parents within the disk root so newly created trees stay non-world.
        $root = realpath($filesystem->path(''));
        $cursor = realpath(dirname($absolute));
        if ($root === false || $cursor === false) {
            return;
        }

        $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        while (str_starts_with($cursor.DIRECTORY_SEPARATOR, $rootPrefix) || $cursor === $root) {
            if ($cursor === $root) {
                @chmod($cursor, self::DIR_MODE);
                break;
            }
            @chmod($cursor, self::DIR_MODE);
            $parent = dirname($cursor);
            if ($parent === $cursor) {
                break;
            }
            $cursor = $parent;
        }
    }

    public static function isWorldAccessible(string $absolutePath): bool
    {
        if (! file_exists($absolutePath)) {
            return false;
        }

        $perms = fileperms($absolutePath);
        if ($perms === false) {
            return false;
        }

        return ($perms & 0007) !== 0;
    }
}
