<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Guards against Windows CRLF leaking into Alpine shell entrypoints.
 */
class DockerShellScriptsLfOnlyTest extends TestCase
{
    /**
     * @return list<string>
     */
    private function scriptPaths(): array
    {
        return [
            base_path('docker/entrypoint.sh'),
            base_path('docker/init-storage-volume.sh'),
            base_path('docker/validate-storage.sh'),
        ];
    }

    public function test_docker_shell_scripts_contain_no_crlf(): void
    {
        foreach ($this->scriptPaths() as $path) {
            $this->assertFileExists($path);
            $bytes = file_get_contents($path);
            $this->assertIsString($bytes);
            $this->assertStringNotContainsString(
                "\r",
                $bytes,
                $path.' must use Unix LF only (no CR/CRLF)'
            );
            $this->assertStringStartsWith('#!', $bytes, $path.' must start with a shebang');
        }
    }
}
