<?php

namespace Tests\Feature;

use App\Modules\Core\Models\User;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Designation;
use App\Modules\HR\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class EmployeeOnboardingAtomicTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_create_login_is_atomic_and_rolls_back_user_on_failure(): void
    {
        $admin = $this->actingAsAdmin();
        $usersBefore = User::query()->count();

        // Force failure after user would be created by supplying a bad designation/department pair
        // that passes FormRequest exists: rules but fails org-scoped service validation.
        $otherOrg = \App\Modules\Core\Models\Organization::create([
            'name' => 'Other',
            'slug' => 'other-'.uniqid(),
            'currency' => 'BDT',
            'country' => 'BD',
        ]);
        $foreignDept = Department::create([
            'organization_id' => $otherOrg->id,
            'code' => 'X',
            'name' => 'Foreign',
            'is_active' => true,
        ]);

        $response = $this->post('/api/v1/hr/employees', [
            'first_name' => 'Atomic',
            'last_name' => 'Fail',
            'email' => 'atomic.fail@alektra.com.bd',
            'account_mode' => 'create_login',
            'roles' => ['engineer'],
            'password' => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
            'department_id' => $foreignDept->id,
            'is_active' => '1',
            'onboard' => '0',
            'photo' => UploadedFile::fake()->image('photo.jpg', 200, 200),
        ], ['Accept' => 'application/json']);

        $response->assertStatus(422);
        $this->assertSame(0, Employee::query()->count());
        $this->assertSame($usersBefore, User::query()->count());
        $this->assertDatabaseMissing('users', ['email' => 'atomic.fail@alektra.com.bd']);
        $this->assertTrue(User::query()->whereKey($admin->id)->exists());
    }

    public function test_email_collision_never_suffixes_and_guides_link_existing(): void
    {
        $admin = $this->actingAsAdmin();
        $existing = User::create([
            'organization_id' => $admin->organization_id,
            'name' => 'Existing',
            'email' => 'project.ctg@alektraepc.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
            'is_system_account' => false,
        ]);
        $existing->assignRole('sales');

        $response = $this->post('/api/v1/hr/employees', [
            'first_name' => 'Project',
            'last_name' => 'CTG',
            'email' => 'project.ctg@alektraepc.com',
            'account_mode' => 'create_login',
            'roles' => ['engineer'],
            'password' => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
            'photo' => UploadedFile::fake()->image('photo.jpg', 200, 200),
        ], ['Accept' => 'application/json']);

        $response->assertStatus(422)
            ->assertJsonPath('meta.action', 'link_existing')
            ->assertJsonPath('meta.user_id', $existing->id);

        $this->assertSame(0, Employee::query()->count());
        $this->assertSame(0, User::query()->where('email', 'like', 'project.ctg%@%')->where('email', '!=', 'project.ctg@alektraepc.com')->count());
        $this->assertDatabaseMissing('users', ['email' => 'project.ctg1@alektraepc.com']);
        $this->assertDatabaseMissing('users', ['email' => 'project.ctg2@alektraepc.com']);
    }

    public function test_create_login_success_and_link_existing_user(): void
    {
        $admin = $this->actingAsAdmin();

        $create = $this->post('/api/v1/hr/employees', [
            'first_name' => 'New',
            'last_name' => 'Engineer',
            'email' => 'new.engineer@alektra.com.bd',
            'account_mode' => 'create_login',
            'roles' => ['engineer'],
            'password' => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
            'is_active' => '1',
            'onboard' => '1',
            'photo' => UploadedFile::fake()->image('photo.jpg', 200, 200),
        ], ['Accept' => 'application/json']);

        $create->assertCreated()
            ->assertJsonPath('data.email', 'new.engineer@alektra.com.bd');

        $employee = Employee::query()->first();
        $this->assertNotNull($employee->user_id);
        $user = User::query()->find($employee->user_id);
        $this->assertTrue($user->hasRole('engineer'));
        $this->assertFalse((bool) $user->is_system_account);

        $orphan = User::create([
            'organization_id' => $admin->organization_id,
            'name' => 'Link Me',
            'email' => 'link.me@alektra.com.bd',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        $orphan->assignRole('viewer');

        $link = $this->post('/api/v1/hr/employees', [
            'first_name' => 'Linked',
            'last_name' => 'Person',
            'email' => 'link.me@alektra.com.bd',
            'account_mode' => 'link_existing',
            'user_id' => $orphan->id,
            'roles' => ['engineer'],
            'photo' => UploadedFile::fake()->image('photo2.jpg', 200, 200),
        ], ['Accept' => 'application/json']);

        $link->assertCreated()->assertJsonPath('data.user_id', $orphan->id);
        $orphan->refresh();
        $this->assertTrue($orphan->hasRole('engineer'));
    }

    public function test_abry_link_command_preserves_reports_and_sets_engineer_role(): void
    {
        $admin = $this->actingAsAdmin();
        $user = User::create([
            'organization_id' => $admin->organization_id,
            'name' => 'Abry Boksh',
            'email' => 'abry.boksh@alektraepc.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        $user->assignRole('sales');

        $this->artisan('employees:link-existing-user', [
            '--email' => 'abry.boksh@alektraepc.com',
            '--name' => 'Abry Boksh',
            '--role' => 'engineer',
        ])->assertSuccessful();

        $this->assertSame(0, Employee::query()->where('user_id', $user->id)->count());

        $this->artisan('employees:link-existing-user', [
            '--email' => 'abry.boksh@alektraepc.com',
            '--name' => 'Abry Boksh',
            '--role' => 'engineer',
            '--apply' => true,
            '--confirm' => 'YES',
        ])->assertSuccessful();

        $employee = Employee::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($employee);
        $this->assertNotEmpty($employee->employee_code);
        $user->refresh();
        $this->assertTrue($user->hasRole('engineer'));
        $this->assertFalse($user->hasRole('sales'));
        $this->assertSame($user->id, $employee->user_id);
    }

    public function test_reporting_manager_validation_and_linkable_users_endpoint(): void
    {
        $admin = $this->actingAsAdmin();

        $manager = Employee::create([
            'organization_id' => $admin->organization_id,
            'employee_code' => 'EMP-00001',
            'first_name' => 'Manager',
            'last_name' => 'One',
            'email' => 'manager@alektra.com.bd',
            'is_active' => true,
            'employment_type' => 'permanent',
            'employment_status' => 'active',
        ]);

        $inactive = Employee::create([
            'organization_id' => $admin->organization_id,
            'employee_code' => 'EMP-00002',
            'first_name' => 'Inactive',
            'last_name' => 'Mgr',
            'email' => 'inactive.mgr@alektra.com.bd',
            'is_active' => false,
            'employment_type' => 'permanent',
            'employment_status' => 'active',
        ]);

        $this->post('/api/v1/hr/employees', [
            'first_name' => 'Report',
            'last_name' => 'ee',
            'email' => 'reporteee@alektra.com.bd',
            'account_mode' => 'none',
            'reporting_manager_id' => $inactive->id,
            'photo' => UploadedFile::fake()->image('photo.jpg', 200, 200),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $ok = $this->post('/api/v1/hr/employees', [
            'first_name' => 'Report',
            'last_name' => 'ee',
            'email' => 'reporteee@alektra.com.bd',
            'account_mode' => 'none',
            'reporting_manager_id' => $manager->id,
            'photo' => UploadedFile::fake()->image('photo.jpg', 200, 200),
        ], ['Accept' => 'application/json']);
        $ok->assertCreated();

        $orphan = User::create([
            'organization_id' => $admin->organization_id,
            'name' => 'Unlinked',
            'email' => 'unlinked@alektra.com.bd',
            'password' => Hash::make('password123'),
            'is_active' => true,
            'is_system_account' => false,
        ]);

        $linkable = $this->getJson('/api/v1/hr/employees/linkable-users');
        $linkable->assertOk();
        $ids = collect($linkable->json('data'))->pluck('id')->all();
        $this->assertContains($orphan->id, $ids);
    }

    public function test_user_management_blocks_normal_create_and_allows_system_account(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/v1/core/users', [
            'name' => 'Normal',
            'email' => 'normal@alektra.com.bd',
            'password' => 'password123',
            'roles' => ['sales'],
        ])->assertStatus(422);

        $this->postJson('/api/v1/core/users', [
            'name' => 'Bot',
            'email' => 'bot@alektra.com.bd',
            'password' => 'password123',
            'roles' => ['viewer'],
            'is_system_account' => true,
            'system_account_reason' => 'API integration service account',
        ])->assertCreated()->assertJsonPath('data.is_system_account', true);
    }

    public function test_password_reset_hashes_and_audits_without_plaintext(): void
    {
        $admin = $this->actingAsAdmin();
        $user = User::create([
            'organization_id' => $admin->organization_id,
            'name' => 'Reset Me',
            'email' => 'reset.me@alektra.com.bd',
            'password' => Hash::make('old-password'),
            'is_active' => true,
        ]);

        $this->postJson("/api/v1/core/users/{$user->id}/reset-password", [
            'password' => 'NewSecure99!',
            'password_confirmation' => 'NewSecure99!',
        ])->assertOk();

        $user->refresh();
        $this->assertTrue(Hash::check('NewSecure99!', $user->password));
        $this->assertTrue((bool) $user->must_change_password);

        $audit = DB::table('audit_logs')->where('event', 'core.user.password_reset')->latest('id')->first();
        $this->assertNotNull($audit);
        $payload = json_encode($audit);
        $this->assertStringNotContainsString('NewSecure99!', (string) $payload);
    }

    public function test_diagnose_orphan_users_is_read_only(): void
    {
        $admin = $this->actingAsAdmin();
        User::create([
            'organization_id' => $admin->organization_id,
            'name' => 'CTG1',
            'email' => 'project.ctg1@alektraepc.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $before = User::query()->count();
        $this->artisan('employees:diagnose-orphan-users')->assertSuccessful();
        $this->assertSame($before, User::query()->count());
        $this->assertDatabaseHas('users', ['email' => 'project.ctg1@alektraepc.com']);
    }

    public function test_designation_department_org_validation_on_employee_create(): void
    {
        $admin = $this->actingAsAdmin();
        $dept = Department::create([
            'organization_id' => $admin->organization_id,
            'code' => 'ENG',
            'name' => 'Engineering',
            'is_active' => true,
        ]);
        $otherDept = Department::create([
            'organization_id' => $admin->organization_id,
            'code' => 'HR',
            'name' => 'HR',
            'is_active' => true,
        ]);
        $designation = Designation::create([
            'organization_id' => $admin->organization_id,
            'department_id' => $dept->id,
            'name' => 'Site Engineer',
            'is_active' => true,
        ]);

        $this->post('/api/v1/hr/employees', [
            'first_name' => 'Mismatch',
            'department_id' => $otherDept->id,
            'designation_id' => $designation->id,
            'account_mode' => 'none',
            'photo' => UploadedFile::fake()->image('photo.jpg', 200, 200),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->post('/api/v1/hr/employees', [
            'first_name' => 'Match',
            'department_id' => $dept->id,
            'designation_id' => $designation->id,
            'account_mode' => 'none',
            'photo' => UploadedFile::fake()->image('photo.jpg', 200, 200),
        ], ['Accept' => 'application/json'])->assertCreated();
    }
}
