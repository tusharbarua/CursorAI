<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class QuotationTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(QuotationTemplateMasterSeeder::class);
    }
}
