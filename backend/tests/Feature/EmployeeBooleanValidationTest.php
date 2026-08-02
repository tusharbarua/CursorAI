<?php

namespace Tests\Feature;

use App\Modules\Core\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeLifecycleEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class EmployeeBooleanValidationTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_boolean_true_creates_active_onboarded_employee(): void
    {
        $this->actingAsAdmin();

        $response = $this->createEmployee([
            'is_active' => true,
            'onboard' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.is_active', true);

        $employee = Employee::query()->first();
        $this->assertNotNull($employee);
        $this->assertTrue($employee->is_active);
        $this->assertSame(1, EmployeeLifecycleEvent::query()->where('event_type', 'onboarded')->count());
    }

    public function test_form_data_one_zero_booleans_accepted(): void
    {
        $this->actingAsAdmin();

        $response = $this->createEmployee([
            'is_active' => '1',
            'onboard' => '0',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.is_active', true);

        $this->assertSame(0, EmployeeLifecycleEvent::query()->where('event_type', 'onboarded')->count());
    }

    public function test_string_true_false_normalized_and_accepted(): void
    {
        $this->actingAsAdmin();

        $response = $this->createEmployee([
            'is_active' => 'true',
            'onboard' => 'false',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.is_active', true);

        $this->assertSame(0, EmployeeLifecycleEvent::query()->where('event_type', 'onboarded')->count());
    }

    public function test_string_false_is_not_treated_as_truthy_for_is_active(): void
    {
        $this->actingAsAdmin();

        $response = $this->createEmployee([
            'is_active' => 'false',
            'onboard' => 'false',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.is_active', false);

        $employee = Employee::query()->first();
        $this->assertFalse($employee->is_active);
    }

    public function test_invalid_boolean_strings_rejected_with_no_partial_records(): void
    {
        $this->actingAsAdmin();
        $usersBefore = User::query()->count();

        foreach (['on', 'yes', 'no', 'maybe'] as $invalid) {
            $response = $this->createEmployee([
                'email' => 'invalid-'.$invalid.'-'.uniqid().'@alektra.com.bd',
                'is_active' => $invalid,
                'onboard' => '1',
            ]);

            $response->assertStatus(422);
            $this->assertArrayHasKey('is_active', $response->json('errors') ?? []);
        }

        $this->assertSame(0, Employee::query()->count());
        $this->assertSame(0, EmployeeLifecycleEvent::query()->count());
        $this->assertSame($usersBefore, User::query()->count());
    }

    public function test_unchecked_explicit_false_disables_active_and_onboard(): void
    {
        $this->actingAsAdmin();

        $response = $this->createEmployee([
            'is_active' => '0',
            'onboard' => '0',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.is_active', false);

        $this->assertSame(0, EmployeeLifecycleEvent::query()->where('event_type', 'onboarded')->count());
    }

    public function test_update_path_accepts_json_bools_and_one_zero_and_true_false_strings(): void
    {
        $admin = $this->actingAsAdmin();

        $create = $this->createEmployee([
            'is_active' => '1',
            'onboard' => '0',
        ]);
        $create->assertCreated();
        $id = $create->json('data.id');

        // JSON real booleans
        $this->putJson("/api/v1/hr/employees/{$id}", [
            'is_active' => false,
        ])->assertOk()->assertJsonPath('data.is_active', false);

        $this->putJson("/api/v1/hr/employees/{$id}", [
            'is_active' => true,
        ])->assertOk()->assertJsonPath('data.is_active', true);

        // Form "1"/"0"
        $this->put("/api/v1/hr/employees/{$id}", [
            'is_active' => '0',
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        // Exact "true"/"false" strings
        $this->putJson("/api/v1/hr/employees/{$id}", [
            'is_active' => 'true',
        ])->assertOk()->assertJsonPath('data.is_active', true);

        $this->putJson("/api/v1/hr/employees/{$id}", [
            'is_active' => 'false',
        ])->assertOk()->assertJsonPath('data.is_active', false);

        $this->putJson("/api/v1/hr/employees/{$id}", [
            'is_active' => 'on',
        ])->assertStatus(422);

        $this->assertTrue(User::query()->whereKey($admin->id)->exists());
    }

    public function test_super_admin_can_create_employee(): void
    {
        $this->actingAsRole('super-admin', null, true);

        $this->createEmployee([
            'is_active' => '1',
            'onboard' => '1',
        ])->assertCreated();
    }

    public function test_unauthorized_viewer_blocked_from_create(): void
    {
        $this->actingAsRole('viewer');

        $this->createEmployee([
            'is_active' => '1',
            'onboard' => '1',
        ])->assertForbidden();

        $this->assertSame(0, Employee::query()->count());
    }

    public function test_default_is_active_true_when_omitted_and_onboard_not_forced(): void
    {
        $this->actingAsAdmin();

        $response = $this->createEmployee([]);

        $response->assertCreated()
            ->assertJsonPath('data.is_active', true);

        $this->assertSame(0, EmployeeLifecycleEvent::query()->where('event_type', 'onboarded')->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function createEmployee(array $overrides): \Illuminate\Testing\TestResponse
    {
        return $this->post('/api/v1/hr/employees', array_merge([
            'first_name' => 'Test',
            'last_name' => 'Employee',
            'email' => 'emp-'.uniqid().'@alektra.com.bd',
            'phone' => '01700000000',
            'employment_type' => 'permanent',
            'employment_status' => 'active',
            'photo' => UploadedFile::fake()->image('photo.jpg', 200, 200),
        ], $overrides), [
            'Accept' => 'application/json',
        ]);
    }
}
