<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Mirrors the private-file hardening contract in docker/init-storage-volume.sh:
 * strip world bits only; never widen intentional 0600 → 0640.
 */
class StorageInitPermissionSafetyTest extends TestCase
{
    public function test_private_hardening_preserves_0600_and_strips_world_bits_only(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('POSIX permission semantics require Linux');
        }

        $root = sys_get_temp_dir().'/alektra-init-safety-'.bin2hex(random_bytes(4));
        $private = $root.'/private';
        $issued = $private.'/quotations/1/issued';
        mkdir($issued, 0750, true);

        $strict = $issued.'/strict-0600.pdf';
        $world = $issued.'/world-0644.pdf';
        file_put_contents($strict, "%PDF-1.4\nstrict\n");
        file_put_contents($world, "%PDF-1.4\nworld\n");
        chmod($strict, 0600);
        chmod($world, 0644);
        $strictHash = hash_file('sha256', $strict);
        $worldHash = hash_file('sha256', $world);

        // Exact private hardening sequence from init-storage-volume.sh (files + dirs).
        $script = <<<'SH'
set -eu
PRIVATE_DIR="$1"
find "${PRIVATE_DIR}" -xdev -mindepth 1 -type d -exec chmod 750 {} \;
find "${PRIVATE_DIR}" -xdev -type d \( -perm -0004 -o -perm -0002 -o -perm -0001 \) -exec chmod o-rwx {} \;
find "${PRIVATE_DIR}" -xdev -type f \( -perm -0004 -o -perm -0002 -o -perm -0001 \) -exec chmod o-rwx {} \;
SH;

        $result = Process::run(['/bin/sh', '-c', $script, 'sh', $private]);
        $this->assertTrue($result->successful(), $result->errorOutput().$result->output());

        clearstatcache(true, $strict);
        clearstatcache(true, $world);
        $this->assertSame(0600, fileperms($strict) & 0777, 'strict 0600 must not be widened');
        $this->assertSame(0640, fileperms($world) & 0777, '0644 must lose world bits → 0640');
        $this->assertSame($strictHash, hash_file('sha256', $strict), 'content must be unchanged');
        $this->assertSame($worldHash, hash_file('sha256', $world), 'content must be unchanged');

        // Cleanup
        @unlink($strict);
        @unlink($world);
        @rmdir($issued);
        @rmdir(dirname($issued));
        @rmdir(dirname(dirname($issued)));
        @rmdir($private);
        @rmdir($root);
    }
}
