<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_costings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->decimal('total_cost', 18, 4)->default(0);
            $table->decimal('quotation_value', 18, 4)->default(0);
            $table->decimal('profit', 18, 4)->default(0);
            $table->decimal('profit_margin_percent', 10, 4)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'quotation_id']);
        });

        Schema::create('quotation_costing_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_costing_id')->constrained('quotation_costings')->cascadeOnDelete();
            $table->foreignId('quotation_line_id')->nullable()->constrained('quotation_lines')->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('item_name');
            $table->decimal('quantity', 18, 4)->default(1);
            $table->string('unit', 32)->default('pcs');
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->decimal('total_cost', 18, 4)->default(0);
            $table->string('source', 32)->default('manual');
            $table->timestamps();

            $table->index(['quotation_costing_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_costing_lines');
        Schema::dropIfExists('quotation_costings');
    }
};
