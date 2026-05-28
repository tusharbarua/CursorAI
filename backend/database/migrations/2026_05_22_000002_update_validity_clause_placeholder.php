<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('quotation_term_clauses')
            ->where('title', 'Validity of Quotation')
            ->where('content', 'like', '%valid for 30 days%')
            ->update([
                'content' => 'This quotation is valid for {{VALIDITY_DAYS}} days from the date of issue unless otherwise stated. Alektra Renewable reserves the right to revise pricing if there are significant changes in equipment costs, exchange rates, or government tax policies after quotation date.',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('quotation_term_clauses')
            ->where('title', 'Validity of Quotation')
            ->where('content', 'like', '%{{VALIDITY_DAYS}}%')
            ->update([
                'content' => 'This quotation is valid for 30 days from the date of issue unless otherwise stated. Alektra Renewable reserves the right to revise pricing if there are significant changes in equipment costs, exchange rates, or government tax policies after quotation date.',
                'updated_at' => now(),
            ]);
    }
};
