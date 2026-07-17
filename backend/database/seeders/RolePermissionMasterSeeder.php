<?php

namespace Database\Seeders;

use App\Support\RolePermissionMaster;
use Illuminate\Database\Seeder;

class RolePermissionMasterSeeder extends Seeder
{
    public function run(): void
    {
        RolePermissionMaster::ensure();
    }
}
