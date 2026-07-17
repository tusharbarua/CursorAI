<?php

namespace Database\Seeders;

use App\Support\InstallationCommissioningMaster;
use Illuminate\Database\Seeder;

class InstallationCommissioningMasterSeeder extends Seeder
{
    public function run(): void
    {
        InstallationCommissioningMaster::ensureForAllOrganizations();
    }
}
