<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $table->string('sku', 50);
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('unit', 20)->default('pcs');
            $table->decimal('standard_cost', 18, 4)->default(0);
            $table->decimal('selling_price', 18, 4)->default(0);
            $table->decimal('vat_rate', 8, 4)->default(15.0000);
            $table->boolean('track_serial')->default(false);
            $table->boolean('track_batch')->default(false);
            $table->decimal('reorder_level', 18, 4)->default(0);
            $table->decimal('wattage', 12, 4)->nullable();
            $table->string('barcode')->nullable();
            $table->foreignId('inventory_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->json('specifications')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'sku']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
