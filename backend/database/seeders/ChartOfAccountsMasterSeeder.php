<?php

namespace Database\Seeders;

use App\Support\ChartOfAccountsMaster;
use Illuminate\Database\Seeder;

class ChartOfAccountsMasterSeeder extends Seeder
{
    public function run(): void
    {
        ChartOfAccountsMaster::ensureForAllOrganizations();
    }
}
