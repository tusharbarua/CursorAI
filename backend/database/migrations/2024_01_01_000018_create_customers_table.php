<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name');
            $table->enum('customer_type', ['residential', 'commercial', 'industrial', 'government'])->default('residential');
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('alternate_phone', 20)->nullable();
            $table->string('tin_number', 20)->nullable();
            $table->string('bin_number', 20)->nullable();
            $table->string('nid_number', 20)->nullable();
            $table->text('billing_address')->nullable();
            $table->text('shipping_address')->nullable();
            $table->string('district', 100)->nullable();
            $table->string('upazila', 100)->nullable();
            $table->decimal('credit_limit', 18, 4)->default(0);
            $table->unsignedSmallInteger('payment_terms_days')->default(0);
            $table->foreignId('account_receivable_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            $table->boolean('is_vat_registered')->default(false);
            $table->boolean('is_active')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
