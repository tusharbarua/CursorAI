<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Core\Models\Organization;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Sales\Models\QuotationTemplate;
use App\Modules\Sales\Models\QuotationTerm;
use App\Support\InstallationCommissioningMaster;
use App\Support\PerWattTierPricing;
use App\Support\ProductCategoryMaster;
use Database\Seeders\ProductionMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InstallationCommissioningMasterSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_installation_product_with_stable_non_null_sku(): void
    {
        $organization = $this->createOrganization('itc-create');

        $stats = InstallationCommissioningMaster::ensureForOrganization($organization->id);

        $this->assertSame(1, $stats['created']);
        $product = Product::query()
            ->where('organization_id', $organization->id)
            ->where('sku', InstallationCommissioningMaster::SKU)
            ->first();

        $this->assertNotNull($product);
        $this->assertNotNull($product->sku);
        $this->assertSame(InstallationCommissioningMaster::SKU, $product->sku);
        $this->assertSame(InstallationCommissioningMaster::NAME, $product->name);
        $this->assertSame('W', $product->unit);
        $this->assertSame('per_watt', $product->pricing_method);
        $this->assertEquals(
            PerWattTierPricing::defaultTiers(),
            PerWattTierPricing::normalizeTiers($product->specifications['watt_price_tiers'] ?? [])
        );
        $this->assertSame(
            'pgsql',
            DB::connection()->getDriverName(),
            'Production-like PostgreSQL schema is required for this suite'
        );
    }

    public function test_sku_is_stable_across_reruns_without_duplicates(): void
    {
        $organization = $this->createOrganization('itc-rerun');

        InstallationCommissioningMaster::ensureForOrganization($organization->id);
        $first = Product::query()
            ->where('organization_id', $organization->id)
            ->where('sku', InstallationCommissioningMaster::SKU)
            ->firstOrFail();

        $secondStats = InstallationCommissioningMaster::ensureForOrganization($organization->id);
        $thirdStats = InstallationCommissioningMaster::ensureForOrganization($organization->id);

        $this->assertSame(0, $secondStats['created']);
        $this->assertSame(0, $thirdStats['created']);
        $this->assertSame(1, Product::query()
            ->where('organization_id', $organization->id)
            ->where('sku', InstallationCommissioningMaster::SKU)
            ->count());
        $this->assertSame(
            $first->id,
            Product::query()->where('organization_id', $organization->id)
                ->where('sku', InstallationCommissioningMaster::SKU)
                ->value('id')
        );
    }

    public function test_adopts_legacy_product_missing_expected_sku(): void
    {
        $organization = $this->createOrganization('itc-legacy');
        ProductCategoryMaster::ensureForOrganization($organization->id);
        $category = ProductCategory::query()
            ->where('organization_id', $organization->id)
            ->where('code', 'ITC')
            ->firstOrFail();

        $legacy = Product::query()->create([
            'organization_id' => $organization->id,
            'category_id' => $category->id,
            'sku' => 'LEGACY-ITC-001',
            'name' => InstallationCommissioningMaster::NAME,
            'unit' => 'pcs',
            'selling_price' => 99.5000,
            'standard_cost' => 12.0000,
            'vat_rate' => 15,
            'is_active' => true,
        ]);

        $stats = InstallationCommissioningMaster::ensureForOrganization($organization->id);

        $legacy->refresh();
        $this->assertSame(0, $stats['created']);
        $this->assertSame(1, $stats['updated']);
        $this->assertSame(InstallationCommissioningMaster::SKU, $legacy->sku);
        $this->assertSame('99.5000', (string) $legacy->selling_price);
        $this->assertSame('12.0000', (string) $legacy->standard_cost);
        $this->assertSame(1, Product::query()
            ->where('organization_id', $organization->id)
            ->where('name', InstallationCommissioningMaster::NAME)
            ->count());
    }

    public function test_sku_collision_keeps_sku_owner_and_leaves_legacy_untouched(): void
    {
        $organization = $this->createOrganization('itc-collision');
        ProductCategoryMaster::ensureForOrganization($organization->id);
        $category = ProductCategory::query()
            ->where('organization_id', $organization->id)
            ->where('code', 'ITC')
            ->firstOrFail();

        $skuOwner = Product::query()->create([
            'organization_id' => $organization->id,
            'category_id' => $category->id,
            'sku' => InstallationCommissioningMaster::SKU,
            'name' => 'Placeholder ITC SKU Owner',
            'unit' => 'W',
            'selling_price' => 1,
            'is_active' => true,
            'specifications' => [
                'pricing_mode' => PerWattTierPricing::PRICING_MODE,
                'watt_price_tiers' => PerWattTierPricing::defaultTiers(),
            ],
        ]);

        $legacy = Product::query()->create([
            'organization_id' => $organization->id,
            'category_id' => $category->id,
            'sku' => 'LEGACY-ITC-COLLISION',
            'name' => InstallationCommissioningMaster::NAME,
            'unit' => 'W',
            'selling_price' => 50,
            'is_active' => true,
        ]);

        InstallationCommissioningMaster::ensureForOrganization($organization->id);

        $skuOwner->refresh();
        $legacy->refresh();

        $this->assertSame(InstallationCommissioningMaster::NAME, $skuOwner->name);
        $this->assertSame(InstallationCommissioningMaster::SKU, $skuOwner->sku);
        $this->assertSame('LEGACY-ITC-COLLISION', $legacy->sku);
        $this->assertSame(InstallationCommissioningMaster::NAME, $legacy->name);
        $this->assertSame(1, Product::query()
            ->where('organization_id', $organization->id)
            ->where('sku', InstallationCommissioningMaster::SKU)
            ->count());
    }

    public function test_installation_pricing_tiers_match_recovered_commercial_rules(): void
    {
        $organization = $this->createOrganization('itc-tiers');
        InstallationCommissioningMaster::ensureForOrganization($organization->id);

        $product = Product::query()
            ->where('organization_id', $organization->id)
            ->where('sku', InstallationCommissioningMaster::SKU)
            ->firstOrFail();

        $tiers = $product->specifications['watt_price_tiers'];
        $normalized = PerWattTierPricing::normalizeTiers($tiers);
        $this->assertEquals(PerWattTierPricing::defaultTiers(), $normalized);
        $this->assertCount(8, $normalized);

        // Adjacent 20–40kW and 40–50kW bands intentionally share 5 BDT/W.
        $this->assertSame(5.0, $normalized[3]['rate_per_watt']);
        $this->assertSame(5.0, $normalized[4]['rate_per_watt']);
        $this->assertSame(40000.0, $normalized[3]['max_watts']);
        $this->assertSame(50000.0, $normalized[4]['max_watts']);
    }

    public function test_production_master_data_seeder_runs_end_to_end_including_later_seeders(): void
    {
        $organization = $this->createOrganization('prod-master');

        $this->seed(ProductionMasterDataSeeder::class);
        $this->seed(ProductionMasterDataSeeder::class);

        $this->assertSame(1, Product::query()
            ->where('organization_id', $organization->id)
            ->where('sku', InstallationCommissioningMaster::SKU)
            ->count());

        $this->assertGreaterThanOrEqual(1, QuotationTemplate::query()
            ->where('organization_id', $organization->id)
            ->count());
        $this->assertGreaterThanOrEqual(1, QuotationTerm::query()
            ->where('organization_id', $organization->id)
            ->count());
        $this->assertGreaterThanOrEqual(1, ChartOfAccount::query()
            ->where('organization_id', $organization->id)
            ->count());

        foreach (['super-admin', 'director', 'accounts', 'sales'] as $roleName) {
            $this->assertTrue(Role::query()->where('name', $roleName)->where('guard_name', 'web')->exists());
        }
        $this->assertTrue(Permission::query()->where('name', 'sales.quotations.update')->where('guard_name', 'web')->exists());
        $this->assertSame(count(ProductCategoryMaster::requiredCodes()), ProductCategory::query()
            ->where('organization_id', $organization->id)
            ->where('is_system', true)
            ->count());
    }

    private function createOrganization(string $slug): Organization
    {
        return Organization::query()->create([
            'name' => 'ITC Org '.$slug,
            'slug' => $slug.'-'.uniqid(),
            'currency' => 'BDT',
            'country' => 'BD',
        ]);
    }
}
