<?php

namespace Database\Seeders;

use App\Support\MountingStructureMaster;
use App\Support\ProductCategoryMaster;
use Illuminate\Database\Seeder;

/**
 * Production-safe master-data seeder for product categories (+ MMS catalogue products).
 *
 * Idempotent: safe to re-run. Does not truncate or delete user products/customers/quotations.
 *
 *   php artisan db:seed --class=ProductCategoryMasterSeeder --force
 *   php artisan alektra:seed-product-categories
 */
class ProductCategoryMasterSeeder extends Seeder
{
    public function run(): void
    {
        $categoryStats = ProductCategoryMaster::ensureForAllOrganizations();
        $mountingStats = MountingStructureMaster::ensureForAllOrganizations();

        $this->command?->info(sprintf(
            'Product categories: orgs=%d created=%d updated=%d restored=%d unchanged=%d',
            $categoryStats['organizations'],
            $categoryStats['created'],
            $categoryStats['updated'],
            $categoryStats['restored'],
            $categoryStats['unchanged']
        ));

        $this->command?->info(sprintf(
            'Mounting MMS products: orgs=%d created=%d updated=%d restored=%d skipped=%d unchanged=%d',
            $mountingStats['organizations'],
            $mountingStats['created'],
            $mountingStats['updated'],
            $mountingStats['restored'],
            $mountingStats['skipped'],
            $mountingStats['unchanged']
        ));
    }
}
