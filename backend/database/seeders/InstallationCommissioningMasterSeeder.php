<?php

namespace Database\Seeders;

use App\Support\InstallationCommissioningMaster;
use Illuminate\Database\Seeder;

class InstallationCommissioningMasterSeeder extends Seeder
{
    public function run(): void
    {
        $stats = InstallationCommissioningMaster::ensureForAllOrganizations();

        $this->command?->info(sprintf(
            'ITC products: orgs=%d created=%d updated=%d restored=%d skipped=%d unchanged=%d',
            $stats['organizations'],
            $stats['created'],
            $stats['updated'],
            $stats['restored'],
            $stats['skipped'],
            $stats['unchanged']
        ));
    }
}
