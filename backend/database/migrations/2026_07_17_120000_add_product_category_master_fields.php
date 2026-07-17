<?php

use App\Support\MountingStructureMaster;
use App\Support\ProductCategoryMaster;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds stable slug / system flags for product categories and backfills master rows.
 * Idempotent and non-destructive: never truncates products or other business data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_categories', function (Blueprint $table) {
            if (! Schema::hasColumn('product_categories', 'slug')) {
                $table->string('slug', 80)->nullable()->after('code');
            }
            if (! Schema::hasColumn('product_categories', 'is_system')) {
                $table->boolean('is_system')->default(false)->after('is_active');
            }
            if (! Schema::hasColumn('product_categories', 'sort_order')) {
                $table->unsignedInteger('sort_order')->default(100)->after('is_system');
            }
        });

        if (! $this->indexExists('product_categories', 'product_categories_org_slug_unique')) {
            Schema::table('product_categories', function (Blueprint $table) {
                $table->unique(['organization_id', 'slug'], 'product_categories_org_slug_unique');
            });
        }

        ProductCategoryMaster::ensureForAllOrganizations();
        MountingStructureMaster::ensureForAllOrganizations();
    }

    public function down(): void
    {
        if ($this->indexExists('product_categories', 'product_categories_org_slug_unique')) {
            Schema::table('product_categories', function (Blueprint $table) {
                $table->dropUnique('product_categories_org_slug_unique');
            });
        }

        Schema::table('product_categories', function (Blueprint $table) {
            $columns = array_values(array_filter([
                Schema::hasColumn('product_categories', 'sort_order') ? 'sort_order' : null,
                Schema::hasColumn('product_categories', 'is_system') ? 'is_system' : null,
                Schema::hasColumn('product_categories', 'slug') ? 'slug' : null,
            ]));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }

    protected function indexExists(string $table, string $index): bool
    {
        $rows = DB::select(
            'select 1 from pg_indexes where schemaname = current_schema() and tablename = ? and indexname = ?',
            [$table, $index]
        );

        return $rows !== [];
    }
};
