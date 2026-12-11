<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Exercises alektra-validate-storage / validate-storage.sh against an isolated temp tree.
 */
class ValidateStorageGuardTest extends TestCase
{
    public function test_validate_storage_rejects_world_readable_private_file_and_accepts_secure_tree(): void
    {
        $script = $this->scriptPath();
        if ($script === null || DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('validate-storage.sh requires Linux runtime with the script available');
        }

        $root = sys_get_temp_dir().'/alektra-storage-guard-'.bin2hex(random_bytes(4));
        $app = $root.'/backend';
        $storageApp = $app.'/storage/app';
        $public = $storageApp.'/public';
        $private = $storageApp.'/private';

        mkdir($app.'/public', 0755, true);
        mkdir($public.'/quotation-templates', 0755, true);
        mkdir($private.'/quotations', 0750, true);
        mkdir($app.'/storage/framework/cache/data', 0755, true);
        mkdir($app.'/bootstrap/cache', 0755, true);
        mkdir($storageApp.'/documents', 0750, true);
        symlink($public, $app.'/public/storage');

        chmod($app.'/storage', 0755);
        chmod($storageApp, 0751);
        chmod($public, 0755);
        chmod($private, 0750);
        chmod($private.'/quotations', 0750);

        file_put_contents($private.'/quotations/secure.pdf', '%PDF secure');
        chmod($private.'/quotations/secure.pdf', 0640);

        $ok = Process::env(['APP_ROOT' => $app])->run(['/bin/sh', $script]);
        $this->assertTrue($ok->successful(), $ok->errorOutput() ?: $ok->output());

        file_put_contents($private.'/quotations/insecure.pdf', '%PDF insecure');
        chmod($private.'/quotations/insecure.pdf', 0644);

        $fail = Process::env(['APP_ROOT' => $app])->run(['/bin/sh', $script]);
        $this->assertFalse($fail->successful());
        $this->assertStringContainsString('world-accessible', $fail->errorOutput().$fail->output());
    }

    protected function scriptPath(): ?string
    {
        foreach ([
            '/usr/local/bin/alektra-validate-storage',
            base_path('docker/validate-storage.sh'),
        ] as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }
}
