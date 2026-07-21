<?php

namespace Tests\Feature;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Support\MountingStructureMaster;
use App\Support\ProductCategoryMaster;
use Database\Seeders\ProductCategoryMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class ProductCategoryMasterSeederTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_seeder_creates_required_categories_without_duplication(): void
    {
        $org = $this->seedPermissions();
        app()->instance('current_organization_id', $org->id);

        $this->seed(ProductCategoryMasterSeeder::class);
        $firstCount = ProductCategory::query()->where('organization_id', $org->id)->count();

        $this->seed(ProductCategoryMasterSeeder::class);
        $secondCount = ProductCategory::query()->where('organization_id', $org->id)->count();

        $this->assertSame(count(ProductCategoryMaster::requiredCodes()), $firstCount);
        $this->assertSame($firstCount, $secondCount);

        foreach (ProductCategoryMaster::requiredCodes() as $code) {
            $this->assertDatabaseHas('product_categories', [
                'organization_id' => $org->id,
                'code' => $code,
                'is_system' => true,
                'is_active' => true,
            ]);
        }
    }

    public function test_existing_products_remain_linked_after_reseeding(): void
    {
        $org = $this->seedPermissions();
        app()->instance('current_organization_id', $org->id);

        ProductCategoryMaster::ensureForOrganization($org->id);

        $category = ProductCategory::query()
            ->where('organization_id', $org->id)
            ->where('code', 'PNL')
            ->firstOrFail();

        $product = Product::query()->create([
            'organization_id' => $org->id,
            'category_id' => $category->id,
            'sku' => 'TEST-PNL-001',
            'name' => 'Test Panel',
            'unit' => 'pcs',
            'selling_price' => 1000,
            'vat_rate' => 15,
            'reorder_level' => 0,
            'minimum_stock' => 0,
            'is_active' => true,
        ]);

        $this->seed(ProductCategoryMasterSeeder::class);

        $product->refresh();
        $category->refresh();

        $this->assertSame($category->id, $product->category_id);
        $this->assertSame('solar-module', $category->slug);
        $this->assertSame('Solar Module', $category->name);
        $this->assertSame(1, Product::query()->where('id', $product->id)->count());
    }

    public function test_alias_aceesories_is_remapped_to_accessories_bos(): void
    {
        $org = $this->seedPermissions();

        $legacy = ProductCategory::query()->create([
            'organization_id' => $org->id,
            'code' => 'TMP-ACC',
            'name' => 'Aceesories',
            'solar_category' => 'accessory',
            'is_active' => true,
        ]);

        ProductCategoryMaster::ensureForOrganization($org->id);

        $legacy->refresh();

        $this->assertSame('ACC', $legacy->code);
        $this->assertSame('accessories-bos', $legacy->slug);
        $this->assertSame('Accessories / Balance of System', $legacy->name);
        $this->assertTrue($legacy->is_system);
    }

    public function test_mounting_mms_products_are_seeded_under_str(): void
    {
        $org = $this->seedPermissions();
        ProductCategoryMaster::ensureForOrganization($org->id);
        MountingStructureMaster::ensureForOrganization($org->id);

        foreach (['MMS-RCC-AT', 'MMS-RCC-EL', 'MMS-MR', 'MMS-LR'] as $sku) {
            $this->assertDatabaseHas('products', [
                'organization_id' => $org->id,
                'sku' => $sku,
            ]);
        }

        $before = Product::query()->where('organization_id', $org->id)->where('sku', 'like', 'MMS-%')->count();
        MountingStructureMaster::ensureForOrganization($org->id);
        $after = Product::query()->where('organization_id', $org->id)->where('sku', 'like', 'MMS-%')->count();

        $this->assertSame($before, $after);
    }

    public function test_system_category_destroy_deactivates_instead_of_deleting(): void
    {
        $user = $this->actingAsAdmin();
        ProductCategoryMaster::ensureForOrganization($user->organization_id);

        $category = ProductCategory::query()
            ->where('organization_id', $user->organization_id)
            ->where('code', 'CBL')
            ->firstOrFail();

        $response = $this->deleteJson("/api/v1/inventory/product-categories/{$category->id}");

        $response->assertOk();
        $this->assertDatabaseHas('product_categories', [
            'id' => $category->id,
            'deleted_at' => null,
            'is_active' => false,
        ]);
    }
}
