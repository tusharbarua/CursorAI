<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_ledger_entries', function (Blueprint $table) {
            $table->unique(
                ['source_type', 'source_id'],
                'supplier_ledger_entries_source_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('supplier_ledger_entries', function (Blueprint $table) {
            $table->dropUnique('supplier_ledger_entries_source_unique');
        });
    }
};
