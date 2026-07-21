<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only diagnosis of product SKU uniqueness / soft-delete conflicts.
 * Does not modify data or expose pricing.
 */
class DiagnoseProductSkuUniquenessCommand extends Command
{
    protected $signature = 'products:diagnose-sku-uniqueness
                            {--organization= : Limit to a single organization ID}';

    protected $description = 'Report soft-deleted SKU conflicts and active duplicate SKUs (read-only)';

    public function handle(): int
    {
        if (! Schema::hasTable('products')) {
            $this->error('products table does not exist.');

            return self::FAILURE;
        }

        $orgId = $this->option('organization');

        $this->info('Product SKU uniqueness diagnosis (read-only)');
        $this->newLine();

        $indexes = DB::select(
            "SELECT indexname, indexdef
             FROM pg_indexes
             WHERE tablename = 'products'
               AND (indexdef ILIKE '%sku%' OR indexname ILIKE '%sku%')
             ORDER BY indexname"
        );
        $this->line('SKU-related indexes:');
        if ($indexes === []) {
            $this->warn('  (none found)');
        }
        foreach ($indexes as $index) {
            $this->line("  - {$index->indexname}: {$index->indexdef}");
        }
        $this->newLine();

        $softDeleted = DB::table('products')
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereNotNull('deleted_at')
            ->count();
        $this->line("Soft-deleted products: {$softDeleted}");

        $blankSku = DB::table('products')
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where(function ($q) {
                $q->whereNull('sku')->orWhere('sku', '');
            })
            ->count();
        $this->line("Blank/null SKUs: {$blankSku}");

        $activeDuplicates = DB::table('products')
            ->select('organization_id', 'sku', DB::raw('COUNT(*) as cnt'))
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereNull('deleted_at')
            ->groupBy('organization_id', 'sku')
            ->havingRaw('COUNT(*) > 1')
            ->orderByDesc('cnt')
            ->limit(50)
            ->get();

        $this->newLine();
        $this->line('Active duplicate SKUs: '.$activeDuplicates->count().' groups (showing up to 50)');
        foreach ($activeDuplicates as $row) {
            $this->line("  org={$row->organization_id} sku={$row->sku} count={$row->cnt}");
        }

        $blockingDeleted = DB::table('products as deleted')
            ->select(
                'deleted.organization_id',
                'deleted.id as deleted_id',
                'deleted.sku',
                'deleted.name',
                'deleted.deleted_at'
            )
            ->when($orgId, fn ($q) => $q->where('deleted.organization_id', $orgId))
            ->whereNotNull('deleted.deleted_at')
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('products as active')
                    ->whereColumn('active.organization_id', 'deleted.organization_id')
                    ->whereColumn('active.sku', 'deleted.sku')
                    ->whereNull('active.deleted_at');
            })
            ->orderBy('deleted.organization_id')
            ->orderBy('deleted.sku')
            ->limit(50)
            ->get();

        $this->newLine();
        $this->line(
            'Soft-deleted SKUs that also have an active product (restore blocked): '
            .$blockingDeleted->count().' (showing up to 50)'
        );
        foreach ($blockingDeleted as $row) {
            $this->line(
                "  org={$row->organization_id} deleted_id={$row->deleted_id} sku={$row->sku} name={$row->name}"
            );
        }

        $deletedOnly = DB::table('products as deleted')
            ->select('deleted.organization_id', 'deleted.id', 'deleted.sku', 'deleted.name', 'deleted.deleted_at')
            ->when($orgId, fn ($q) => $q->where('deleted.organization_id', $orgId))
            ->whereNotNull('deleted.deleted_at')
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('products as active')
                    ->whereColumn('active.organization_id', 'deleted.organization_id')
                    ->whereColumn('active.sku', 'deleted.sku')
                    ->whereNull('active.deleted_at');
            })
            ->orderByDesc('deleted.deleted_at')
            ->limit(50)
            ->get();

        $this->newLine();
        $this->line(
            'Soft-deleted SKUs that would block create-with-same-SKU (restore preferred): '
            .$deletedOnly->count().' (showing up to 50)'
        );
        foreach ($deletedOnly as $row) {
            $this->line(
                "  org={$row->organization_id} id={$row->id} sku={$row->sku} name={$row->name} deleted_at={$row->deleted_at}"
            );
        }

        $duplicateNames = DB::table('products')
            ->select('organization_id', 'name', DB::raw('COUNT(*) as cnt'))
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereNull('deleted_at')
            ->groupBy('organization_id', 'name')
            ->havingRaw('COUNT(*) > 1')
            ->orderByDesc('cnt')
            ->limit(20)
            ->get();

        $this->newLine();
        $this->line('Active duplicate names (allowed by policy): '.$duplicateNames->count().' groups (sample 20)');
        foreach ($duplicateNames as $row) {
            $this->line("  org={$row->organization_id} name={$row->name} count={$row->cnt}");
        }

        $this->newLine();
        $this->info('Diagnosis complete. No data was modified.');

        return self::SUCCESS;
    }
}
