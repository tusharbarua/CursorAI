<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('financial_years')) {
            return;
        }

        Schema::table('financial_years', function (Blueprint $table) {
            if (! Schema::hasColumn('financial_years', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('closed_by')->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('financial_years') || ! Schema::hasColumn('financial_years', 'created_by')) {
            return;
        }

        Schema::table('financial_years', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
