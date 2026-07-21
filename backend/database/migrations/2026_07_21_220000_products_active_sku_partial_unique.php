<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Replace products (organization_id, sku) unique constraint with a partial unique
 * index that applies only to active (non-soft-deleted) rows.
 *
 * Soft-deleted products retain their SKU historically; recreation of the same SKU
 * is handled in application code via restore conflict (409), not by reusing the row.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('products')) {
            return;
        }

        $duplicates = DB::table('products')
            ->select('organization_id', 'sku', DB::raw('COUNT(*) as cnt'))
            ->whereNull('deleted_at')
            ->groupBy('organization_id', 'sku')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicates->isNotEmpty()) {
            $sample = $duplicates->take(5)->map(fn ($row) => "org={$row->organization_id} sku={$row->sku}")->implode('; ');

            throw new \RuntimeException(
                'Cannot create active-SKU partial unique index: duplicate active SKUs exist. Sample: '.$sample
            );
        }

        // Drop legacy unique constraint (PostgreSQL name from Blueprint::unique).
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_organization_id_sku_unique');

        // Also drop if it was created as an index with a different name.
        DB::statement('DROP INDEX IF EXISTS products_organization_id_sku_unique');

        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS products_organization_id_sku_active_unique
             ON products (organization_id, sku)
             WHERE deleted_at IS NULL'
        );
    }

    public function down(): void
    {
        if (! Schema::hasTable('products')) {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS products_organization_id_sku_active_unique');

        // Restore previous full unique constraint (includes soft-deleted rows).
        // Fail if soft-deleted + active share an SKU — that is expected after this migration.
        $blocking = DB::table('products')
            ->select('organization_id', 'sku', DB::raw('COUNT(*) as cnt'))
            ->groupBy('organization_id', 'sku')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($blocking->isNotEmpty()) {
            throw new \RuntimeException(
                'Cannot restore full SKU unique constraint while soft-deleted and active rows share SKUs. Resolve conflicts first.'
            );
        }

        DB::statement(
            'CREATE UNIQUE INDEX products_organization_id_sku_unique ON products (organization_id, sku)'
        );
    }
};
