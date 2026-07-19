<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fixed-asset register foundation. FX gain/loss posting remains deferred (BDT-only through Phase 6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixed_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('asset_code', 40);
            $table->string('name');
            $table->string('category', 60)->nullable();
            $table->date('acquisition_date')->nullable();
            $table->decimal('acquisition_cost', 20, 4)->default(0);
            $table->decimal('salvage_value', 20, 4)->default(0);
            $table->unsignedInteger('useful_life_months')->nullable();
            $table->string('depreciation_method', 30)->default('straight_line');
            $table->decimal('accumulated_depreciation', 20, 4)->default(0);
            $table->foreignId('asset_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            $table->foreignId('accum_dep_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            $table->foreignId('dep_expense_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            $table->string('currency', 3)->default('BDT');
            $table->decimal('exchange_rate', 18, 8)->default(1);
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'asset_code']);
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_assets');
    }
};
