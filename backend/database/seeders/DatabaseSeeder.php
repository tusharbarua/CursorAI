<?php

namespace Database\Seeders;

use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Services\ChartOfAccountService;
use App\Modules\Core\Models\FinancialYear;
use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectStage;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Lead;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $adminEmail = trim((string) env('SEED_ADMIN_EMAIL'));
        $adminPassword = (string) env('SEED_ADMIN_PASSWORD');

        if ($adminEmail === '' || strlen($adminPassword) < 12) {
            throw new \RuntimeException(
                'SEED_ADMIN_EMAIL and SEED_ADMIN_PASSWORD (minimum 12 characters) are required for demo seeding.'
            );
        }

        $this->call(RolePermissionSeeder::class);

        $org = Organization::create([
            'name' => 'Alektra Renewable',
            'slug' => 'alektra-renewable',
            'legal_name' => 'Alektra Renewable Ltd.',
            'tin_number' => '123456789',
            'bin_number' => '000123456-0001',
            'email' => 'info@alektraepc.com',
            'phone' => '+8801712345678',
            'address' => 'House 12, Road 5, Dhanmondi, Dhaka-1205',
            'city' => 'Dhaka',
            'district' => 'Dhaka',
            'country' => 'BD',
            'currency' => 'BDT',
            'default_vat_rate' => 15.0000,
            'timezone' => 'Asia/Dhaka',
        ]);

        app()->instance('current_organization_id', $org->id);

        $fy = FinancialYear::create([
            'organization_id' => $org->id,
            'name' => 'FY 2025-26',
            'code' => 'FY2526',
            'start_date' => '2025-07-01',
            'end_date' => '2026-06-30',
            'is_active' => true,
        ]);

        for ($i = 1; $i <= 12; $i++) {
            FiscalPeriod::create([
                'organization_id' => $org->id,
                'financial_year_id' => $fy->id,
                'name' => date('F Y', mktime(0, 0, 0, ($i + 6) % 12 + 1, 1, 2025 + intdiv($i + 5, 12))),
                'period_number' => $i,
                'start_date' => date('Y-m-01', mktime(0, 0, 0, ($i + 6) % 12 + 1, 1, 2025 + intdiv($i + 5, 12))),
                'end_date' => date('Y-m-t', mktime(0, 0, 0, ($i + 6) % 12 + 1, 1, 2025 + intdiv($i + 5, 12))),
            ]);
        }

        $settings = [
            ['group' => 'general', 'key' => 'company_name', 'value' => 'Alektra Renewable'],
            ['group' => 'accounting', 'key' => 'default_vat_rate', 'value' => '15'],
            ['group' => 'accounting', 'key' => 'currency', 'value' => 'BDT'],
            ['group' => 'sales', 'key' => 'quotation_validity_days', 'value' => '30'],
            ['group' => 'projects', 'key' => 'default_project_stages', 'value' => '15'],
            ['group' => 'banking', 'key' => 'bank_name', 'value' => 'Dutch-Bangla Bank PLC'],
            ['group' => 'banking', 'key' => 'branch', 'value' => 'Dhanmondi Branch, Dhaka'],
            ['group' => 'banking', 'key' => 'account_name', 'value' => 'Alektra Renewable Ltd.'],
            ['group' => 'banking', 'key' => 'account_number', 'value' => '123-4567890123'],
            ['group' => 'banking', 'key' => 'routing_number', 'value' => '090260123'],
            ['group' => 'banking', 'key' => 'swift_code', 'value' => 'DBBLBDDH'],
            ['group' => 'procurement', 'key' => 'po_general_terms', 'value' => \App\Support\ProcurementPoTerms::DEFAULT_GENERAL_TERMS],
        ];

        foreach ($settings as $setting) {
            Setting::create(array_merge($setting, ['organization_id' => $org->id]));
        }

        $admin = User::create([
            'organization_id' => $org->id,
            'employee_code' => 'EMP001',
            'name' => 'System Administrator',
            'email' => $adminEmail,
            'phone' => '+8801712345678',
            'password' => Hash::make($adminPassword),
            'is_active' => true,
            'has_financial_access' => true,
        ]);
        $admin->assignRole(Role::findByName('super-admin', 'web'));
        $admin->forceFill(['email_verified_at' => now()])->save();

        (new ChartOfAccountService)->seedDefaultCoa($org->id);

        $this->call(InventorySeeder::class);
        $this->call(QuotationTemplateSeeder::class);
        $this->call(QuotationTermsSeeder::class);

        $customer = Customer::create([
            'organization_id' => $org->id,
            'code' => 'CUST-00001',
            'name' => 'Rahim Solar Home',
            'contact_person' => 'Abdul Rahim',
            'customer_type' => 'residential',
            'phone' => '+8801812345678',
            'email' => 'rahim@example.com',
            'nid_number' => '1234567890',
            'billing_address' => 'House 45, Road 8, Dhanmondi, Dhaka',
            'site_address' => 'House 45, Road 8, Dhanmondi, Dhaka',
            'district' => 'Dhaka',
            'lead_source' => 'referral',
            'assigned_sales_engineer_id' => $admin->id,
            'credit_limit' => 500000,
            'status' => 'active',
            'is_vat_registered' => false,
            'is_active' => true,
        ]);

        $lead = Lead::create([
            'organization_id' => $org->id,
            'lead_number' => 'LEAD-2025-001',
            'customer_id' => $customer->id,
            'contact_name' => 'Abdul Rahim',
            'phone' => '+8801812345678',
            'stage' => 'qualified',
            'project_type' => 'on_grid',
            'estimated_capacity_kw' => 5.0000,
            'estimated_value' => 450000.0000,
            'district' => 'Dhaka',
        ]);

        $project = Project::create([
            'organization_id' => $org->id,
            'project_code' => 'PRJ-2025-001',
            'name' => 'Rahim 5kW On-Grid Solar',
            'customer_id' => $customer->id,
            'lead_id' => $lead->id,
            'project_type' => 'on_grid',
            'status' => 'active',
            'current_stage' => 'design',
            'stage_number' => 4,
            'capacity_kw' => 5.0000,
            'contract_value' => 450000.0000,
            'vat_amount' => 67500.0000,
            'district' => 'Dhaka',
            'site_address' => 'House 45, Road 8, Dhanmondi',
            'project_manager_id' => $admin->id,
        ]);

        $stages = [
            ['stage_code' => 'lead', 'stage_name' => 'Lead', 'stage_number' => 1],
            ['stage_code' => 'survey', 'stage_name' => 'Site Survey', 'stage_number' => 2],
            ['stage_code' => 'quotation', 'stage_name' => 'Quotation', 'stage_number' => 3],
            ['stage_code' => 'design', 'stage_name' => 'Design & BOM', 'stage_number' => 4],
            ['stage_code' => 'procurement', 'stage_name' => 'Procurement', 'stage_number' => 5],
            ['stage_code' => 'installation', 'stage_name' => 'Installation', 'stage_number' => 6],
            ['stage_code' => 'net_metering', 'stage_name' => 'Net Metering', 'stage_number' => 7],
            ['stage_code' => 'commissioning', 'stage_name' => 'Commissioning', 'stage_number' => 8],
            ['stage_code' => 'handover', 'stage_name' => 'Handover', 'stage_number' => 9],
        ];

        foreach ($stages as $stage) {
            ProjectStage::create(array_merge($stage, [
                'organization_id' => $org->id,
                'project_id' => $project->id,
                'status' => $stage['stage_number'] < 4 ? 'completed' : ($stage['stage_number'] === 4 ? 'in_progress' : 'pending'),
            ]));
        }

        $lead->update(['converted_at' => now(), 'converted_project_id' => $project->id, 'stage' => 'won']);

        $this->call(HrLeaveTypeSeeder::class);
    }
}
