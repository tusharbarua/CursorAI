<?php

namespace Tests\Feature;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Inventory\Exceptions\DeletedProductSkuConflictException;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Services\ProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class ProductSkuUniquenessTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_similar_active_inverter_products_with_unique_skus_are_allowed(): void
    {
        [, , $category] = $this->seedInventoryOrg();

        $variants = [
            ['sku' => 'INV-SOLIS-16-1P-ON', 'name' => 'Solis 16 kW Single-Phase On-Grid Inverter', 'brand' => 'Solis', 'model' => 'S16-1P', 'inverter_type' => 'Ongrid'],
            ['sku' => 'INV-SOLIS-16-3P-ON', 'name' => 'Solis 16 kW Three-Phase On-Grid Inverter', 'brand' => 'Solis', 'model' => 'S16-3P', 'inverter_type' => 'Ongrid'],
            ['sku' => 'INV-SOLIS-16-3P-LV', 'name' => 'Solis 16 kW Three-Phase Low-Voltage Hybrid Inverter', 'brand' => 'Solis', 'model' => 'S16-LV', 'inverter_type' => 'Hybrid', 'hybrid_voltage_level' => 'hybrid-low-voltage'],
            ['sku' => 'INV-SOLIS-16-3P-HV', 'name' => 'Solis 16 kW Three-Phase High-Voltage Hybrid Inverter', 'brand' => 'Solis', 'model' => 'S16-HV', 'inverter_type' => 'Hybrid', 'hybrid_voltage_level' => 'hybrid-high-voltage'],
            ['sku' => 'INV-SUNGROW-16-3P', 'name' => 'Sungrow 16 kW Three-Phase Hybrid Inverter', 'brand' => 'Sungrow', 'model' => 'SG16', 'inverter_type' => 'Hybrid', 'hybrid_voltage_level' => 'hybrid-high-voltage'],
        ];

        foreach ($variants as $variant) {
            $this->postJson('/api/v1/inventory/products', array_merge([
                'category_id' => $category->id,
                'capacity_kw' => 16,
                'unit' => 'pcs',
                'selling_price' => 100000,
            ], $variant))->assertCreated();
        }

        $this->assertSame(5, Product::query()->whereNull('deleted_at')->count());
    }

    public function test_active_duplicate_sku_is_rejected_with_field_error(): void
    {
        [$org, , $category] = $this->seedInventoryOrg();

        $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'INV-DUP-001',
            'name' => 'First inverter',
            'selling_price' => 1000,
        ])->assertCreated();

        $response = $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'INV-DUP-001',
            'name' => 'Second inverter',
            'selling_price' => 2000,
        ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('INV-DUP-001', (string) data_get($response->json(), 'errors.sku.0'));
        $this->assertSame(1, Product::query()->where('organization_id', $org->id)->where('sku', 'INV-DUP-001')->count());
    }

    public function test_uppercase_versus_lowercase_active_duplicate_is_rejected(): void
    {
        [, , $category] = $this->seedInventoryOrg();

        $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'Inv-Case-01',
            'name' => 'Cased SKU',
            'selling_price' => 1,
        ])->assertCreated()->assertJsonPath('data.sku', 'INV-CASE-01');

        $response = $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'inv-case-01',
            'name' => 'Lowercase duplicate',
            'selling_price' => 2,
        ]);

        $response->assertStatus(422);
        $this->assertNotEmpty(data_get($response->json(), 'errors.sku'));
    }

    public function test_leading_and_trailing_space_duplicates_are_rejected(): void
    {
        [, , $category] = $this->seedInventoryOrg();

        $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'SPACE-SKU-1',
            'name' => 'Base',
            'selling_price' => 1,
        ])->assertCreated();

        $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => ' SPACE-SKU-1',
            'name' => 'Leading space',
            'selling_price' => 2,
        ])->assertStatus(422)->assertJsonValidationErrors(['sku']);

        $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'SPACE-SKU-1 ',
            'name' => 'Trailing space',
            'selling_price' => 3,
        ])->assertStatus(422)->assertJsonValidationErrors(['sku']);
    }

    public function test_creation_normalizes_sku_to_uppercase_trimmed(): void
    {
        [, , $category] = $this->seedInventoryOrg();

        $response = $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => '  abc-norm-1  ',
            'name' => 'Normalized create',
            'selling_price' => 1,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.sku', 'ABC-NORM-1');
        $this->assertSame('ABC-NORM-1', Product::query()->find($response->json('data.id'))?->sku);
    }

    public function test_update_normalizes_sku(): void
    {
        [, , $category] = $this->seedInventoryOrg();

        $create = $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'UPD-OLD',
            'name' => 'Update me',
            'selling_price' => 1,
        ])->assertCreated();

        $id = (int) $create->json('data.id');

        $update = $this->putJson('/api/v1/inventory/products/'.$id, [
            'sku' => '  upd-new  ',
            'name' => 'Update me',
        ]);

        $update->assertOk();
        $update->assertJsonPath('data.sku', 'UPD-NEW');
        $this->assertSame('UPD-NEW', Product::query()->find($id)?->sku);
    }

    public function test_soft_deleted_sku_returns_structured_conflict_instead_of_generic_failure(): void
    {
        [$org, , $category] = $this->seedInventoryOrg();

        $create = $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'INV-SOLIS-16KW-HYB',
            'name' => 'Solis 16 kW Hybrid Inverter',
            'brand' => 'Solis',
            'model' => 'S16-HYB',
            'selling_price' => 150000,
        ]);
        $create->assertCreated();
        $productId = (int) $create->json('data.id');

        $this->deleteJson('/api/v1/inventory/products/'.$productId)->assertOk();
        $this->assertNotNull(Product::withTrashed()->find($productId)?->deleted_at);

        $response = $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'INV-SOLIS-16KW-HYB',
            'name' => 'Solis 16 kW Hybrid Inverter (new)',
            'selling_price' => 160000,
        ]);

        $response->assertStatus(409);
        $response->assertJsonPath('code', 'DELETED_PRODUCT_EXISTS');
        $response->assertJsonPath('deleted_product.id', $productId);
        $response->assertJsonPath('deleted_product.sku', 'INV-SOLIS-16KW-HYB');
        $response->assertJsonPath('actions.0', 'restore');
        $this->assertSame(
            1,
            Product::withTrashed()->where('organization_id', $org->id)->where('sku', 'INV-SOLIS-16KW-HYB')->count()
        );
    }

    public function test_deleted_product_lookup_is_case_insensitive(): void
    {
        [, , $category] = $this->seedInventoryOrg();

        $create = $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'ARCH-CASE-1',
            'name' => 'Archive case',
            'selling_price' => 1,
        ])->assertCreated();

        $productId = (int) $create->json('data.id');
        $this->deleteJson('/api/v1/inventory/products/'.$productId)->assertOk();

        $response = $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'arch-case-1',
            'name' => 'Recreate lowercase',
            'selling_price' => 2,
        ]);

        $response->assertStatus(409);
        $response->assertJsonPath('code', 'DELETED_PRODUCT_EXISTS');
        $response->assertJsonPath('deleted_product.id', $productId);
    }

    public function test_restore_preserves_product_id_and_clears_deleted_at(): void
    {
        [, , $category] = $this->seedInventoryOrg();

        $create = $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'INV-RESTORE-1',
            'name' => 'Restore me',
            'selling_price' => 5000,
        ])->assertCreated();

        $productId = (int) $create->json('data.id');
        $this->deleteJson('/api/v1/inventory/products/'.$productId)->assertOk();

        $restore = $this->postJson('/api/v1/inventory/products/'.$productId.'/restore');
        $restore->assertOk();
        $restore->assertJsonPath('data.id', $productId);
        $restore->assertJsonPath('data.sku', 'INV-RESTORE-1');
        $this->assertNull($restore->json('data.deleted_at'));
        $this->assertNull(Product::query()->find($productId)?->deleted_at);
        $this->assertSame(
            1,
            Product::query()->where('sku', 'INV-RESTORE-1')->whereNull('deleted_at')->count()
        );
    }

    public function test_restore_writes_audit_log(): void
    {
        [, , $category] = $this->seedInventoryOrg();

        $create = $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'AUDIT-RESTORE-1',
            'name' => 'Audit restore',
            'selling_price' => 1,
        ])->assertCreated();

        $productId = (int) $create->json('data.id');
        $this->deleteJson('/api/v1/inventory/products/'.$productId)->assertOk();
        $this->postJson('/api/v1/inventory/products/'.$productId.'/restore')->assertOk();

        $this->assertTrue(
            AuditLog::query()
                ->where('event', 'product.restored')
                ->where('auditable_id', $productId)
                ->exists()
        );
    }

    public function test_restore_blocked_by_active_normalized_sku_conflict(): void
    {
        [$org, , $category] = $this->seedInventoryOrg();
        $service = app(ProductService::class);

        $archived = $service->create($org->id, [
            'category_id' => $category->id,
            'sku' => 'ARCHIVED-TEMP',
            'name' => 'Will archive',
            'selling_price' => 1,
        ]);
        $service->delete($archived);

        $service->create($org->id, [
            'category_id' => $category->id,
            'sku' => 'RESTORE-BLOCK',
            'name' => 'Active owner',
            'selling_price' => 2,
        ]);

        // Legacy archived casing/spacing that normalizes to the active SKU.
        Product::withTrashed()->whereKey($archived->id)->update(['sku' => ' restore-block ']);

        $this->expectException(ValidationException::class);
        $service->restore(Product::withTrashed()->findOrFail($archived->id));
    }

    public function test_restore_normalizes_sku(): void
    {
        [$org, , $category] = $this->seedInventoryOrg();
        $service = app(ProductService::class);

        $product = $service->create($org->id, [
            'category_id' => $category->id,
            'sku' => 'RESTORE-NORM',
            'name' => 'Normalize on restore',
            'selling_price' => 1,
        ]);
        $service->delete($product);

        Product::withTrashed()->whereKey($product->id)->update(['sku' => '  restore-norm  ']);

        $restored = $service->restore(Product::withTrashed()->findOrFail($product->id));
        $this->assertSame('RESTORE-NORM', $restored->sku);
    }

    public function test_null_sku_on_create_auto_generates(): void
    {
        [, , $category] = $this->seedInventoryOrg();

        $response = $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'name' => 'Auto SKU product',
            'selling_price' => 1,
        ]);

        $response->assertCreated();
        $sku = $response->json('data.sku');
        $this->assertIsString($sku);
        $this->assertNotSame('', $sku);
        $this->assertSame(strtoupper($sku), $sku);
    }

    public function test_blank_sku_on_create_auto_generates(): void
    {
        [, , $category] = $this->seedInventoryOrg();

        $response = $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => '   ',
            'name' => 'Blank SKU product',
            'selling_price' => 1,
        ]);

        $response->assertCreated();
        $sku = $response->json('data.sku');
        $this->assertIsString($sku);
        $this->assertNotSame('', trim($sku));
    }

    public function test_same_name_with_different_skus_is_allowed(): void
    {
        [$org, , $category] = $this->seedInventoryOrg();

        $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'NAME-A-1',
            'name' => '16 kW Hybrid Inverter',
            'brand' => 'Solis',
            'selling_price' => 1,
        ])->assertCreated();

        $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'NAME-A-2',
            'name' => '16 kW Hybrid Inverter',
            'brand' => 'Growatt',
            'selling_price' => 2,
        ])->assertCreated();

        $this->assertSame(
            2,
            Product::query()->where('organization_id', $org->id)->where('name', '16 kW Hybrid Inverter')->count()
        );
    }

    public function test_same_capacity_with_different_specs_is_allowed(): void
    {
        [, , $category] = $this->seedInventoryOrg();

        $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'CAP-16-1P',
            'name' => 'BrandX 16 kW inverter',
            'capacity_kw' => 16,
            'inverter_type' => 'Ongrid',
            'selling_price' => 10,
        ])->assertCreated();

        $this->postJson('/api/v1/inventory/products', [
            'category_id' => $category->id,
            'sku' => 'CAP-16-3P',
            'name' => 'BrandX 16 kW inverter',
            'capacity_kw' => 16,
            'inverter_type' => 'Hybrid',
            'hybrid_voltage_level' => 'hybrid-low-voltage',
            'selling_price' => 11,
        ])->assertCreated();

        $this->assertSame(2, Product::query()->count());
    }

    public function test_service_blocks_recreate_of_soft_deleted_sku(): void
    {
        [$org, , $category] = $this->seedInventoryOrg();

        $indexes = collect(DB::select(
            "SELECT indexname FROM pg_indexes WHERE tablename = 'products' AND indexname LIKE '%sku%'"
        ))->pluck('indexname');

        $this->assertTrue(
            $indexes->contains('products_organization_id_sku_active_unique')
            || $indexes->contains('products_organization_id_sku_unique'),
            'Expected an SKU uniqueness index on products'
        );

        $product = app(ProductService::class)->create($org->id, [
            'category_id' => $category->id,
            'sku' => 'POLICY-SKU-1',
            'name' => 'Policy product',
            'selling_price' => 1,
        ]);

        app(ProductService::class)->delete($product);

        $this->expectException(DeletedProductSkuConflictException::class);
        app(ProductService::class)->create($org->id, [
            'category_id' => $category->id,
            'sku' => 'POLICY-SKU-1',
            'name' => 'Recreate attempt',
            'selling_price' => 2,
        ]);
    }

    /**
     * @return array{0: \App\Modules\Core\Models\Organization, 1: \App\Modules\Core\Models\User, 2: ProductCategory}
     */
    private function seedInventoryOrg(): array
    {
        $org = $this->seedPermissions();
        $admin = $this->actingAsRole('super-admin', $org, true);
        Sanctum::actingAs($admin);
        app()->instance('current_organization_id', $org->id);

        $category = ProductCategory::query()->create([
            'organization_id' => $org->id,
            'code' => 'INV'.substr(uniqid(), -4),
            'name' => 'Inverter',
            'slug' => 'inverter-'.uniqid(),
            'solar_category' => 'inverter',
            'is_active' => true,
        ]);

        return [$org, $admin, $category];
    }
}
