<?php

namespace Tests\Feature;

use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\HrEmployeeFileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class EmployeePhotoSecurityValidationTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    protected HrEmployeeFileService $files;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->files = app(HrEmployeeFileService::class);
    }

    public function test_truncated_png_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->files->assertValidPhoto($this->upload('x.png', "\x89PNG\r\n\x1a\n\x00\x00", 'image/png'));
    }

    public function test_truncated_webp_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->files->assertValidPhoto($this->upload('x.webp', 'RIFF....WEBP', 'image/webp'));
    }

    public function test_html_masquerading_as_jpeg_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->files->assertValidPhoto($this->upload('x.jpg', '<html><script>alert(1)</script></html>', 'image/jpeg'));
    }

    public function test_php_extension_is_rejected_even_with_image_bytes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $bytes = $this->makeImageBytes('jpeg');
        $this->files->assertValidPhoto($this->upload('shell.php', $bytes, 'image/jpeg'));
    }

    public function test_svg_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->files->assertValidPhoto($this->upload(
            'x.svg',
            '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"></svg>',
            'image/svg+xml'
        ));
    }

    public function test_failed_replacement_keeps_previous_photo(): void
    {
        $admin = $this->actingAsAdmin();
        $oldBytes = $this->makeImageBytes('png');
        $oldPath = 'hr/employees/emp-keep/photo/profile-old.png';
        Storage::disk('local')->put($oldPath, $oldBytes);

        $employee = Employee::create([
            'organization_id' => $admin->organization_id,
            'employee_code' => 'EMP-KEEP-1',
            'first_name' => 'Keep',
            'last_name' => 'Old',
            'email' => 'keep.old@example.test',
            'is_active' => true,
            'photo_path' => $oldPath,
            'photo_mime_type' => 'image/png',
            'photo_size' => strlen($oldBytes),
        ]);

        try {
            app(\App\Modules\HR\Services\EmployeeService::class)->update(
                $employee,
                ['first_name' => 'Keep'],
                $this->upload('bad.jpg', '%PDF-1.4', 'image/jpeg')
            );
            $this->fail('Expected invalid photo to throw');
        } catch (InvalidArgumentException|\Throwable) {
            // expected
        }

        $employee->refresh();
        $this->assertSame($oldPath, $employee->photo_path);
        $this->assertTrue(Storage::disk('local')->exists($oldPath));
        $this->assertSame(hash('sha256', $oldBytes), hash('sha256', Storage::disk('local')->get($oldPath)));
    }

    protected function upload(string $name, string $binary, string $mime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'empsec_');
        $this->assertNotFalse($path);
        file_put_contents($path, $binary);

        return new UploadedFile($path, $name, $mime, null, true);
    }

    protected function makeImageBytes(string $format): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD required for fixture synthesis');
        }
        $image = imagecreatetruecolor(8, 8);
        imagefilledrectangle($image, 0, 0, 7, 7, imagecolorallocate($image, 1, 2, 3));
        ob_start();
        $ok = match ($format) {
            'jpeg' => imagejpeg($image, null, 90),
            'png' => imagepng($image),
            'webp' => function_exists('imagewebp') ? imagewebp($image, null, 80) : false,
            default => false,
        };
        imagedestroy($image);
        $binary = (string) ob_get_clean();
        if ($ok === false || $binary === '') {
            $this->markTestSkipped("Cannot synthesize {$format}");
        }

        return $binary;
    }
}
