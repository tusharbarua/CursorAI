<?php

namespace Tests\Feature;

use App\Modules\Core\Models\User;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Designation;
use App\Modules\HR\Models\Employee;
use App\Modules\Projects\Models\Project;
use App\Modules\Reporting\Models\DailyConveyanceEntry;
use App\Modules\Reporting\Models\DailyConveyanceMonthlyReport;
use App\Modules\Sales\Models\Customer;
use App\Support\RolePermissionMaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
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

        $response->assertStatus(422)
            ->assertJsonPath('meta.rolled_back', true);
        $this->assertNotEmpty($response->json('meta.correlation_id'));
        $this->assertStringContainsString('Reference:', (string) $response->json('message'));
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
        $this->assertNotEmpty($response->json('meta.correlation_id'));

        $this->assertSame(0, Employee::query()->count());
        $this->assertSame(0, User::query()->where('email', 'like', 'project.ctg%@%')->where('email', '!=', 'project.ctg@alektraepc.com')->count());
        $this->assertDatabaseMissing('users', ['email' => 'project.ctg1@alektraepc.com']);
        $this->assertDatabaseMissing('users', ['email' => 'project.ctg2@alektraepc.com']);
    }

    public function test_create_login_success_attributes_source_and_correlation(): void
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
        $this->assertSame('hr.employee_onboarding', $user->creation_source);
        $this->assertSame($admin->id, (int) $user->created_by);
        $this->assertNotEmpty($user->creation_correlation_id);
        $this->assertTrue(Hash::check('SecurePass1!', $user->password));
        $this->assertTrue((bool) $user->must_change_password);
    }

    public function test_link_existing_user_via_onboarding(): void
    {
        $admin = $this->actingAsAdmin();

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

    public function test_abry_link_command_preserves_reports_roles_and_direct_permissions(): void
    {
        $admin = $this->actingAsAdmin();
        $dept = Department::create([
            'organization_id' => $admin->organization_id,
            'code' => 'ENG',
            'name' => 'Engineering',
            'is_active' => true,
        ]);
        $designation = Designation::create([
            'organization_id' => $admin->organization_id,
            'department_id' => $dept->id,
            'name' => 'Jnr Engineer',
            'is_active' => true,
        ]);

        $user = User::create([
            'organization_id' => $admin->organization_id,
            'name' => 'Abry Boksh',
            'email' => 'project.ctg@alektraepc.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        $user->assignRole('sales');

        $custom = Permission::firstOrCreate(
            ['name' => 'reporting.daily-conveyance.export', 'guard_name' => 'web'],
            ['module' => 'reporting']
        );
        $user->givePermissionTo($custom);

        $report = DailyConveyanceMonthlyReport::query()->create([
            'organization_id' => $admin->organization_id,
            'user_id' => $user->id,
            'report_year' => 2026,
            'report_month' => 1,
            'status' => 'draft',
        ]);
        $entry = DailyConveyanceEntry::query()->create([
            'organization_id' => $admin->organization_id,
            'monthly_report_id' => $report->id,
            'user_id' => $user->id,
            'conveyance_date' => '2026-01-10',
            'started_from' => 'Office',
            'departure_time' => '09:00',
            'destination' => 'Site',
            'arrival_time' => '10:00',
            'transport_means' => 'bus',
            'amount' => 120.50,
            'remarks' => 'Abry trip',
            'created_by' => $user->id,
        ]);

        $customer = Customer::query()->create([
            'organization_id' => $admin->organization_id,
            'code' => 'CUST-ABRY-'.uniqid(),
            'name' => 'Abry Customer',
            'is_active' => true,
        ]);
        $project = Project::query()->create([
            'organization_id' => $admin->organization_id,
            'project_code' => 'PRJ-ABRY-'.uniqid(),
            'name' => 'Abry Project',
            'customer_id' => $customer->id,
            'project_type' => 'commercial',
            'status' => 'active',
            'current_stage' => 'installation',
            'stage_number' => 1,
            'created_by' => $user->id,
        ]);
        $expenseId = DB::table('project_expense_entries')->insertGetId([
            'organization_id' => $admin->organization_id,
            'project_id' => $project->id,
            'entry_date' => '2026-01-12',
            'expense_type' => 'travel',
            'total_amount' => 500,
            'remarks' => 'Abry expense',
            'status' => 'draft',
            'created_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('employees:link-existing-user', [
            '--email' => 'project.ctg@alektraepc.com',
            '--name' => 'Abry Boksh',
            '--department' => 'Engineering',
            '--designation' => 'Jnr Engineer',
            '--dob' => '2000-12-20',
            '--joining-date' => '2026-01-05',
            '--role' => 'engineer',
            '--role-policy' => 'single-primary',
            '--organization' => (string) $admin->organization_id,
        ])->assertSuccessful();

        $this->assertSame(0, Employee::query()->where('user_id', $user->id)->count());

        $this->artisan('employees:link-existing-user', [
            '--email' => 'project.ctg@alektraepc.com',
            '--name' => 'Abry Boksh',
            '--department' => 'Engineering',
            '--designation' => 'Jnr Engineer',
            '--dob' => '2000-12-20',
            '--joining-date' => '2026-01-05',
            '--role' => 'engineer',
            '--role-policy' => 'single-primary',
            '--organization' => (string) $admin->organization_id,
            '--apply' => true,
            '--confirm' => 'YES',
        ])->assertSuccessful();

        $employee = Employee::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($employee);
        $this->assertNotEmpty($employee->employee_code);
        $this->assertSame($dept->id, (int) $employee->department_id);
        $this->assertSame($designation->id, (int) $employee->designation_id);
        $this->assertSame('2000-12-20', optional($employee->date_of_birth)?->format('Y-m-d'));
        $this->assertSame('2026-01-05', optional($employee->join_date)?->format('Y-m-d'));

        $user->refresh();
        $this->assertTrue($user->hasRole('engineer'));
        $this->assertFalse($user->hasRole('sales'));
        $this->assertSame($user->id, $employee->user_id);
        $this->assertSame($employee->employee_code, $user->employee_code);
        $this->assertTrue($user->hasDirectPermission('reporting.daily-conveyance.export'));

        $this->assertSame(1, DailyConveyanceEntry::query()->where('user_id', $user->id)->count());
        $entry->refresh();
        $this->assertSame('120.50', (string) $entry->amount);
        $this->assertSame('Abry trip', $entry->remarks);
        $this->assertSame($user->id, (int) $entry->user_id);

        $expense = DB::table('project_expense_entries')->where('id', $expenseId)->first();
        $this->assertNotNull($expense);
        $this->assertSame($user->id, (int) $expense->created_by);
        $this->assertSame('500.0000', (string) $expense->total_amount);
        $this->assertSame('Abry expense', $expense->remarks);

        $audit = DB::table('audit_logs')->where('event', 'hr.employee.linked_existing_user')->latest('id')->first();
        $this->assertNotNull($audit);
        $payload = (string) json_encode($audit);
        $this->assertStringContainsString('engineer', $payload);
        $this->assertStringContainsString('single-primary', $payload);
    }

    public function test_link_command_rejects_wrong_organization_id(): void
    {
        $admin = $this->actingAsAdmin();
        $user = User::create([
            'organization_id' => $admin->organization_id,
            'name' => 'Org Check',
            'email' => 'org.check@alektraepc.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->artisan('employees:link-existing-user', [
            '--email' => $user->email,
            '--name' => 'Org Check',
            '--organization' => (string) ($admin->organization_id + 999),
        ])->assertFailed();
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

        $created = $this->postJson('/api/v1/core/users', [
            'name' => 'Bot',
            'email' => 'bot@alektra.com.bd',
            'password' => 'password123',
            'roles' => ['viewer'],
            'is_system_account' => true,
            'system_account_reason' => 'API integration service account',
        ])->assertCreated()
            ->assertJsonPath('data.is_system_account', true);

        $bot = User::query()->where('email', 'bot@alektra.com.bd')->first();
        $this->assertSame('core.system_account', $bot->creation_source);
        $this->assertNotEmpty($bot->creation_correlation_id);
        $this->assertTrue(Hash::check('password123', $bot->password));
        $this->assertTrue((bool) $bot->must_change_password);
        $this->assertStringNotContainsString('password123', (string) json_encode($created->json()));
    }

    public function test_must_change_password_blocks_api_until_password_updated(): void
    {
        $org = $this->seedPermissions();
        $user = User::create([
            'organization_id' => $org->id,
            'name' => 'Must Change',
            'email' => 'must.change@alektra.com.bd',
            'password' => Hash::make('TempPass99!'),
            'is_active' => true,
            'must_change_password' => true,
        ]);
        $user->assignRole('viewer');

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'must.change@alektra.com.bd',
            'password' => 'TempPass99!',
        ])->assertOk()
            ->assertJsonPath('data.must_change_password', true);

        $token = $login->json('data.token');
        $this->withToken($token)
            ->getJson('/api/v1/hr/employees')
            ->assertStatus(403)
            ->assertJsonPath('code', 'MUST_CHANGE_PASSWORD');

        $this->withToken($token)
            ->putJson('/api/v1/auth/password', [
                'current_password' => 'TempPass99!',
                'password' => 'NewSecure99!',
                'password_confirmation' => 'NewSecure99!',
            ])->assertOk();

        $user->refresh();
        $this->assertFalse((bool) $user->must_change_password);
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

    public function test_diagnose_orphan_users_reports_attribution_fields_read_only(): void
    {
        $admin = $this->actingAsAdmin();
        User::create([
            'organization_id' => $admin->organization_id,
            'name' => 'CTG',
            'email' => 'project.ctg@alektraepc.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
            'creation_source' => null,
            'created_by' => null,
            'creation_correlation_id' => null,
        ]);
        User::create([
            'organization_id' => $admin->organization_id,
            'name' => 'CTG1',
            'email' => 'project.ctg1@alektraepc.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        User::create([
            'organization_id' => $admin->organization_id,
            'name' => 'CTG2',
            'email' => 'project.ctg2@alektraepc.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $before = User::query()->count();
        $this->artisan('employees:diagnose-orphan-users')
            ->assertSuccessful()
            ->expectsOutputToContain('UNKNOWN')
            ->expectsOutputToContain('project.ctg@alektraepc.com')
            ->expectsOutputToContain('project.ctg1@alektraepc.com')
            ->expectsOutputToContain('project.ctg2@alektraepc.com');
        $this->assertSame($before, User::query()->count());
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

    public function test_designation_store_requires_org_department_and_lists_department_name(): void
    {
        $admin = $this->actingAsAdmin();
        $dept = Department::create([
            'organization_id' => $admin->organization_id,
            'code' => 'ENG',
            'name' => 'Engineering',
            'is_active' => true,
        ]);

        $this->postJson('/api/v1/hr/designations', [
            'name' => 'Jnr Engineer',
            'department_id' => $dept->id,
            'is_active' => true,
        ])->assertCreated()
            ->assertJsonPath('data.department.name', 'Engineering');

        $otherOrg = \App\Modules\Core\Models\Organization::create([
            'name' => 'Other Org',
            'slug' => 'other-desig-'.uniqid(),
            'currency' => 'BDT',
            'country' => 'BD',
        ]);
        $foreign = Department::create([
            'organization_id' => $otherOrg->id,
            'code' => 'X',
            'name' => 'Foreign Dept',
            'is_active' => true,
        ]);

        $this->postJson('/api/v1/hr/designations', [
            'name' => 'Bad',
            'department_id' => $foreign->id,
        ])->assertStatus(422);
    }

    public function test_duplicate_employees_user_id_preflight_fails_clearly(): void
    {
        $admin = $this->actingAsAdmin();
        $user = User::create([
            'organization_id' => $admin->organization_id,
            'name' => 'Dup Link',
            'email' => 'dup.link@alektra.com.bd',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        // Drop unique index first so we can stage duplicates for preflight coverage.
        DB::statement('DROP INDEX IF EXISTS employees_user_id_unique_not_null');

        Employee::create([
            'organization_id' => $admin->organization_id,
            'user_id' => $user->id,
            'employee_code' => 'EMP-DUP-1',
            'first_name' => 'Dup',
            'last_name' => 'One',
            'email' => 'dup1@alektra.com.bd',
            'is_active' => true,
            'employment_type' => 'permanent',
            'employment_status' => 'active',
        ]);
        Employee::create([
            'organization_id' => $admin->organization_id,
            'user_id' => $user->id,
            'employee_code' => 'EMP-DUP-2',
            'first_name' => 'Dup',
            'last_name' => 'Two',
            'email' => 'dup2@alektra.com.bd',
            'is_active' => true,
            'employment_type' => 'permanent',
            'employment_status' => 'active',
        ]);

        $migration = require base_path('database/migrations/2026_08_05_180000_hr_employee_user_linking_hardening.php');

        try {
            $migration->up();
            $this->fail('Expected RuntimeException for duplicate user_id');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('duplicate active employees.user_id', $e->getMessage());
            $this->assertStringContainsString('no silent merge/delete', strtolower($e->getMessage()));
        }
    }

    public function test_role_permission_master_adds_system_account_without_wiping(): void
    {
        RolePermissionMaster::ensure();

        $role = Role::findByName('super-admin', 'web');
        $kept = Permission::firstOrCreate(
            ['name' => 'hr.employees.view', 'guard_name' => 'web'],
            ['module' => 'hr']
        );
        $role->syncPermissions([$kept]);
        $before = $role->permissions()->pluck('name')->sort()->values()->all();

        RolePermissionMaster::ensure();
        $role->refresh();

        $after = $role->permissions()->pluck('name')->sort()->values()->all();
        $this->assertContains('hr.employees.view', $after);
        $this->assertContains('core.users.create-system-account', $after);
        $this->assertTrue(count($after) >= count($before));
        // Custom matrix not replaced by full sync wipe
        $this->assertNotSame(
            Permission::where('guard_name', 'web')->count(),
            $role->permissions()->count()
        );
    }
}
