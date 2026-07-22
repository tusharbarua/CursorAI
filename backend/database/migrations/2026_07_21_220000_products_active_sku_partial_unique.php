<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Replace products (organization_id, sku) unique constraint with a partial unique
 * index that applies only to active (non-soft-deleted) rows and is case/space
 * insensitive via LOWER(BTRIM(sku)).
 *
 * Soft-deleted products retain their SKU historically; recreation of the same
 * normalized SKU is handled in application code via restore conflict (409).
 *
 * Blank/null SKUs are excluded from the unique index.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('products')) {
            return;
        }

        $duplicates = DB::table('products')
            ->select(
                'organization_id',
                DB::raw('LOWER(BTRIM(sku)) as normalized_sku'),
                DB::raw('COUNT(*) as cnt')
            )
            ->whereNull('deleted_at')
            ->whereNotNull('sku')
            ->whereRaw("BTRIM(sku) <> ''")
            ->groupBy('organization_id', DB::raw('LOWER(BTRIM(sku))'))
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicates->isNotEmpty()) {
            $sample = $duplicates->take(5)->map(
                fn ($row) => "org={$row->organization_id} sku={$row->normalized_sku}"
            )->implode('; ');

            throw new \RuntimeException(
                'Cannot create active-SKU partial unique index: duplicate active normalized SKUs exist. Sample: '.$sample
            );
        }

        // Drop legacy unique constraint/index and any prior active-only index.
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_organization_id_sku_unique');
        DB::statement('DROP INDEX IF EXISTS products_organization_id_sku_unique');
        DB::statement('DROP INDEX IF EXISTS products_organization_id_sku_active_unique');

        DB::statement(
            'CREATE UNIQUE INDEX products_organization_id_sku_active_unique
             ON products (organization_id, (LOWER(BTRIM(sku))))
             WHERE deleted_at IS NULL
               AND sku IS NOT NULL
               AND BTRIM(sku) <> \'\''
        );
    }

    public function down(): void
    {
        if (! Schema::hasTable('products')) {
            return;
        }

        // Detect collisions BEFORE dropping the active-only index so production data
        // and the partial unique index remain unchanged when rollback is unsafe.
        $blocking = DB::table('products')
            ->select(
                'organization_id',
                DB::raw('LOWER(BTRIM(sku)) as normalized_sku'),
                DB::raw('COUNT(*) as cnt'),
                DB::raw('COUNT(*) FILTER (WHERE deleted_at IS NULL) as active_cnt'),
                DB::raw('COUNT(*) FILTER (WHERE deleted_at IS NOT NULL) as archived_cnt')
            )
            ->whereNotNull('sku')
            ->whereRaw("BTRIM(sku) <> ''")
            ->groupBy('organization_id', DB::raw('LOWER(BTRIM(sku))'))
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($blocking->isNotEmpty()) {
            $sample = $blocking->take(5)->map(function ($row) {
                return "org={$row->organization_id} sku={$row->normalized_sku}"
                    ." total={$row->cnt} active={$row->active_cnt} archived={$row->archived_cnt}";
            })->implode('; ');

            throw new \RuntimeException(
                'Cannot restore full SKU unique constraint: normalized SKU collisions exist '
                .'(active/archive, multiple archived, or case/space variants). '
                .'Application rollback may retain the active-only partial index. '
                .'No products were deleted, renamed, or merged. Sample: '.$sample
            );
        }

        DB::statement('DROP INDEX IF EXISTS products_organization_id_sku_active_unique');

        DB::statement(
            'CREATE UNIQUE INDEX products_organization_id_sku_unique ON products (organization_id, sku)'
        );
    }
};
