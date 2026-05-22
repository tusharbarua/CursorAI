<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('proposal_number', 30);
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('quotation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->date('proposal_date');
            $table->enum('status', ['draft', 'sent', 'accepted', 'rejected'])->default('draft');
            $table->decimal('system_capacity_kw', 12, 4)->nullable();
            $table->decimal('annual_generation_kwh', 18, 4)->nullable();
            $table->decimal('estimated_savings_bdt', 18, 4)->nullable();
            $table->unsignedSmallInteger('payback_years')->nullable();
            $table->decimal('total_investment', 18, 4)->default(0);
            $table->decimal('vat_amount', 18, 4)->default(0);
            $table->json('technical_specs')->nullable();
            $table->string('pdf_path')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'proposal_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proposals');
    }
};
