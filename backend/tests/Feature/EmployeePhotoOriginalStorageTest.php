<?php

namespace Tests\Feature;

use App\Modules\Core\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\HrEmployeeFileService;
use App\Support\PrivateStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class EmployeePhotoOriginalStorageTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_service_source_does_not_call_gd_encoders(): void
    {
        $source = (string) file_get_contents((new \ReflectionClass(HrEmployeeFileService::class))->getFileName());
        $this->assertStringNotContainsString('imagewebp(', $source);
        $this->assertStringNotContainsString('imagejpeg(', $source);
        $this->assertStringNotContainsString('imagepng(', $source);
        $this->assertStringNotContainsString('imagecreatefrom', $source);
        $this->assertStringNotContainsString('toOptimizedWebp', $source);
    }

    public function test_create_employee_stores_original_jpeg_without_conversion(): void
    {
        $this->actingAsAdmin();
        $bytes = $this->makeImageBytes('jpeg');
        $response = $this->postEmployee([
            'first_name' => 'Jpeg',
            'last_name' => 'Original',
            'email' => 'jpeg.original@example.test',
            'account_mode' => 'none',
            'photo' => $this->fixtureUpload('photo.jpg', $bytes, 'image/jpeg'),
        ]);

        $response->assertCreated();
        $employee = Employee::query()->findOrFail($response->json('data.id'));
        $this->assertSame('image/jpeg', $employee->photo_mime_type);
        $this->assertMatchesRegularExpression('/\.jpe?g$/i', (string) $employee->photo_path);
        $this->assertSame(hash('sha256', $bytes), hash('sha256', Storage::disk('local')->get($employee->photo_path)));
    }

    public function test_create_employee_stores_original_png_without_conversion(): void
    {
        $this->actingAsAdmin();
        $bytes = $this->makeImageBytes('png');
        $response = $this->postEmployee([
            'first_name' => 'Png',
            'last_name' => 'Original',
            'email' => 'png.original@example.test',
            'account_mode' => 'none',
            'photo' => $this->fixtureUpload('photo.png', $bytes, 'image/png'),
        ]);

        $response->assertCreated();
        $employee = Employee::query()->findOrFail($response->json('data.id'));
        $this->assertSame('image/png', $employee->photo_mime_type);
        $this->assertStringEndsWith('.png', (string) $employee->photo_path);
        $this->assertSame(hash('sha256', $bytes), hash('sha256', Storage::disk('local')->get($employee->photo_path)));
    }

    public function test_create_employee_stores_original_webp_without_conversion(): void
    {
        $this->actingAsAdmin();
        $bytes = $this->makeImageBytes('webp');
        $response = $this->postEmployee([
            'first_name' => 'Webp',
            'last_name' => 'Original',
            'email' => 'webp.original@example.test',
            'account_mode' => 'none',
            'photo' => $this->fixtureUpload('photo.webp', $bytes, 'image/webp'),
        ]);

        $response->assertCreated();
        $employee = Employee::query()->findOrFail($response->json('data.id'));
        $this->assertSame('image/webp', $employee->photo_mime_type);
        $this->assertStringEndsWith('.webp', (string) $employee->photo_path);
        $this->assertSame(hash('sha256', $bytes), hash('sha256', Storage::disk('local')->get($employee->photo_path)));
    }

    public function test_spoofed_pdf_as_jpg_rejects_without_creating_user_or_employee(): void
    {
        $admin = $this->actingAsAdmin();
        $usersBefore = User::query()->count();

        $response = $this->postEmployee([
            'first_name' => 'Bad',
            'last_name' => 'Mime',
            'email' => 'bad.mime@example.test',
            'account_mode' => 'create_login',
            'roles' => ['engineer'],
            'password' => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
            'photo' => $this->fixtureUpload('photo.jpg', '%PDF-1.4 not-an-image', 'image/jpeg'),
        ]);

        $response->assertStatus(422);
        $this->assertNotEmpty($response->json('errors.photo') ?? $response->json('message'));
        $this->assertSame(0, Employee::query()->count());
        $this->assertSame($usersBefore, User::query()->count());
        $this->assertDatabaseMissing('users', ['email' => 'bad.mime@example.test']);
        $this->assertTrue(User::query()->whereKey($admin->id)->exists());
    }

    public function test_truncated_jpeg_is_rejected(): void
    {
        $this->actingAsAdmin();

        $response = $this->postEmployee([
            'first_name' => 'Trunc',
            'last_name' => 'Jpeg',
            'email' => 'trunc.jpeg@example.test',
            'account_mode' => 'none',
            'photo' => $this->fixtureUpload('broken.jpg', "\xFF\xD8\xFF\xE0", 'image/jpeg'),
        ]);

        $response->assertStatus(422);
        $this->assertSame(0, Employee::query()->count());
    }

    public function test_existing_webp_photo_remains_servable_with_correct_mime(): void
    {
        $admin = $this->actingAsAdmin();
        $path = 'hr/employees/emp-legacy/photo/profile.webp';
        $bytes = $this->makeImageBytes('webp');
        Storage::disk('local')->put($path, $bytes);

        $employee = Employee::create([
            'organization_id' => $admin->organization_id,
            'employee_code' => 'EMP-LEGACY-1',
            'first_name' => 'Legacy',
            'last_name' => 'Webp',
            'email' => 'legacy.webp@example.test',
            'is_active' => true,
            'photo_path' => $path,
            'photo_mime_type' => 'image/webp',
            'photo_size' => strlen($bytes),
        ]);

        $url = URL::temporarySignedRoute('hr.employee-photo.signed', now()->addMinutes(5), [
            'employee' => $employee->id,
        ]);

        $this->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_photo_replacement_deletes_old_only_after_success(): void
    {
        $admin = $this->actingAsAdmin();
        $oldBytes = $this->makeImageBytes('png');
        $oldPath = 'hr/employees/emp-replace/photo/profile-old.png';
        Storage::disk('local')->put($oldPath, $oldBytes);

        $employee = Employee::create([
            'organization_id' => $admin->organization_id,
            'employee_code' => 'EMP-REP-1',
            'first_name' => 'Replace',
            'last_name' => 'Me',
            'email' => 'replace.me@example.test',
            'is_active' => true,
            'photo_path' => $oldPath,
            'photo_mime_type' => 'image/png',
            'photo_size' => strlen($oldBytes),
        ]);

        $newBytes = $this->makeImageBytes('jpeg');
        $response = $this->call(
            'POST',
            "/api/v1/hr/employees/{$employee->id}",
            [
                '_method' => 'PUT',
                'first_name' => 'Replace',
                'last_name' => 'Me',
            ],
            [],
            ['photo' => $this->fixtureUpload('new.jpg', $newBytes, 'image/jpeg')],
            $this->transformHeadersToServerVars([
                'Accept' => 'application/json',
            ])
        );

        $response->assertOk();
        $employee->refresh();
        $this->assertSame('image/jpeg', $employee->photo_mime_type);
        $this->assertNotSame($oldPath, $employee->photo_path);
        $this->assertFalse(Storage::disk('local')->exists($oldPath));
        $this->assertSame(hash('sha256', $newBytes), hash('sha256', Storage::disk('local')->get($employee->photo_path)));
    }

    public function test_unsigned_photo_retrieval_is_rejected(): void
    {
        $admin = $this->actingAsAdmin();
        $path = 'hr/employees/emp-sec/photo/profile.webp';
        Storage::disk('local')->put($path, $this->makeImageBytes('webp'));
        $employee = Employee::create([
            'organization_id' => $admin->organization_id,
            'employee_code' => 'EMP-SEC-1',
            'first_name' => 'Sec',
            'last_name' => 'Photo',
            'is_active' => true,
            'photo_path' => $path,
            'photo_mime_type' => 'image/webp',
        ]);

        $this->get("/api/v1/hr/employees/{$employee->id}/photo/signed")->assertForbidden();
    }

    public function test_store_photo_applies_private_permission_contract_on_real_disk(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('POSIX mode bits are not enforceable on Windows.');
        }

        $admin = $this->actingAsAdmin();
        $employee = Employee::create([
            'organization_id' => $admin->organization_id,
            'employee_code' => 'EMP-PERM-1',
            'first_name' => 'Perm',
            'last_name' => 'Check',
            'is_active' => true,
        ]);

        $meta = app(HrEmployeeFileService::class)->storePhoto(
            $employee,
            $this->fixtureUpload('perm.jpg', $this->makeImageBytes('jpeg'), 'image/jpeg')
        );

        $absolute = Storage::disk('local')->path($meta['photo_path']);
        $this->assertFileExists($absolute);
        $this->assertFalse(PrivateStorage::isWorldAccessible($absolute));
        $this->assertSame(PrivateStorage::FILE_MODE, fileperms($absolute) & 0777);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function postEmployee(array $payload): \Illuminate\Testing\TestResponse
    {
        return $this->post('/api/v1/hr/employees', array_merge([
            'is_active' => '1',
            'onboard' => '0',
        ], $payload), ['Accept' => 'application/json']);
    }

    protected function fixtureUpload(string $name, string $binary, string $mime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'empphoto_');
        $this->assertNotFalse($path);
        file_put_contents($path, $binary);

        return new UploadedFile($path, $name, $mime, null, true);
    }

    protected function makeImageBytes(string $format): string
    {
        // Prefer static WebP so production-equivalent runtimes without imagewebp() still test WebP storage.
        if ($format === 'webp') {
            $bytes = base64_decode('UklGRiIAAABXRUJQVlA4IBYAAAAwAQCdASoBAAEADsD+JaQAA3AAAAAA', true);
            $this->assertNotFalse($bytes);
            $this->assertNotSame('', $bytes);

            return $bytes;
        }

        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD is required to synthesize fixture images in this test environment.');
        }

        $image = imagecreatetruecolor(16, 16);
        $this->assertNotFalse($image);
        $color = imagecolorallocate($image, 12, 84, 160);
        imagefilledrectangle($image, 0, 0, 15, 15, $color);

        ob_start();
        $ok = match ($format) {
            'jpeg' => imagejpeg($image, null, 90),
            'png' => imagepng($image),
            default => false,
        };
        imagedestroy($image);
        $binary = (string) ob_get_clean();

        if ($ok === false || $binary === '') {
            $this->markTestSkipped("Unable to synthesize {$format} fixture in this environment.");
        }

        return $binary;
    }
}
