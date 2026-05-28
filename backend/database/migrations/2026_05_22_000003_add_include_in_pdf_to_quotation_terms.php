<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotation_terms', function (Blueprint $table) {
            if (! Schema::hasColumn('quotation_terms', 'include_in_pdf')) {
                $table->boolean('include_in_pdf')->default(true)->after('is_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('quotation_terms', function (Blueprint $table) {
            if (Schema::hasColumn('quotation_terms', 'include_in_pdf')) {
                $table->dropColumn('include_in_pdf');
            }
        });
    }
};
