<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class QuotationTermsSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(QuotationTermsMasterSeeder::class);
    }
}
