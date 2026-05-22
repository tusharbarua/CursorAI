<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roi_calculations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name')->nullable();
            $table->decimal('system_capacity_kw', 12, 4);
            $table->decimal('total_investment', 18, 4);
            $table->decimal('annual_generation_kwh', 18, 4)->nullable();
            $table->decimal('tariff_rate_bdt', 8, 4)->default(8.5000);
            $table->decimal('annual_savings', 18, 4)->nullable();
            $table->decimal('payback_years', 8, 4)->nullable();
            $table->decimal('roi_percentage', 8, 4)->nullable();
            $table->unsignedSmallInteger('system_life_years')->default(25);
            $table->json('input_parameters')->nullable();
            $table->json('results')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roi_calculations');
    }
};
