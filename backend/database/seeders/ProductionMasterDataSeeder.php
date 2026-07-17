<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class ProductionMasterDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ProductCategoryMasterSeeder::class,
            InstallationCommissioningMasterSeeder::class,
            RolePermissionMasterSeeder::class,
            QuotationTemplateMasterSeeder::class,
            QuotationTermsMasterSeeder::class,
            ChartOfAccountsMasterSeeder::class,
        ]);
    }
}
