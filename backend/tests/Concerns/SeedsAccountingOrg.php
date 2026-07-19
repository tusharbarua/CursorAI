<?php

namespace Tests\Concerns;

use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\AccountingPeriodService;
use App\Modules\Accounting\Services\ChartOfAccountService;
use App\Modules\Accounting\Services\TaxCalculationService;
use App\Modules\Core\Models\FinancialYear;
use App\Modules\Core\Models\Organization;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Sales\Models\Customer;
use App\Support\RolePermissionMaster;
use Spatie\Permission\PermissionRegistrar;

trait SeedsAccountingOrg
{
    protected function seedAccountingOrg(): Organization
    {
        $org = $this->seedPermissions();
        app(ChartOfAccountService::class)->seedDefaultCoa($org->id);
        app(AccountMappingService::class)->ensureDefaults($org->id);
        app(TaxCalculationService::class)->ensureDefaultTaxCodes($org->id);

        $fy = FinancialYear::query()->create([
            'organization_id' => $org->id,
            'name' => 'FY Test 2025-27',
            'code' => 'FY'.substr(uniqid(), -10),
            'start_date' => '2025-01-01',
            'end_date' => '2027-12-31',
            'is_active' => true,
            'is_closed' => false,
        ]);
        app(AccountingPeriodService::class)->ensurePeriodsForFinancialYear($fy);

        RolePermissionMaster::ensure();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $org;
    }

    protected function makeCustomer(int $orgId, float $opening = 0): Customer
    {
        return Customer::query()->create([
            'organization_id' => $orgId,
            'code' => 'C-'.uniqid(),
            'name' => 'Sample Customer',
            'phone' => '01735954844',
            'status' => 'active',
            'opening_balance' => $opening,
            'currency' => 'BDT',
        ]);
    }

    protected function makeSupplier(int $orgId, float $opening = 0): Supplier
    {
        return Supplier::query()->create([
            'organization_id' => $orgId,
            'code' => 'S-'.uniqid(),
            'name' => 'Sample Supplier',
            'phone' => '01735954844',
            'status' => 'active',
            'is_active' => true,
            'opening_balance' => $opening,
        ]);
    }
}
