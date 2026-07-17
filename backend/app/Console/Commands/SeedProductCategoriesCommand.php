<?php

namespace App\Console\Commands;

use Database\Seeders\ProductCategoryMasterSeeder;
use Illuminate\Console\Command;

class SeedProductCategoriesCommand extends Command
{
    protected $signature = 'alektra:seed-product-categories
        {--dry-run : Show planned master codes without writing}';

    protected $description = 'Idempotently ensure product category master data (and MMS catalogue products) for all organizations. Production-safe.';

    public function handle(): int
    {
        if ($this->option('dry-run')) {
            $this->table(
                ['code', 'slug', 'name', 'solar_category'],
                collect(\App\Support\ProductCategoryMaster::definitions())
                    ->map(fn (array $row) => [
                        $row['code'],
                        $row['slug'],
                        $row['name'],
                        $row['solar_category'],
                    ])
                    ->all()
            );

            return self::SUCCESS;
        }

        $this->info('Seeding product category master data…');
        $this->call(ProductCategoryMasterSeeder::class);

        return self::SUCCESS;
    }
}
