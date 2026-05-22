<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_of_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            $table->string('code', 30);
            $table->string('name');
            $table->enum('root_type', ['asset', 'liability', 'equity', 'income', 'expense']);
            $table->enum('account_type', ['bank', 'cash', 'receivable', 'payable', 'vat_input', 'vat_output', 'inventory', 'cogs', 'other'])->default('other');
            $table->boolean('is_group')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('currency', 3)->default('BDT');
            $table->decimal('opening_balance', 18, 4)->default(0);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'root_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chart_of_accounts');
    }
};
