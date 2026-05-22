<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('project_code', 30);
            $table->string('name');
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('project_type', ['on_grid', 'off_grid', 'hybrid', 'pump', 'commercial', 'industrial'])->default('on_grid');
            $table->enum('status', ['planning', 'active', 'on_hold', 'completed', 'cancelled'])->default('planning');
            $table->string('current_stage', 50)->default('lead');
            $table->unsignedTinyInteger('stage_number')->default(1);
            $table->decimal('capacity_kw', 12, 4)->nullable();
            $table->decimal('contract_value', 18, 4)->default(0);
            $table->decimal('vat_amount', 18, 4)->default(0);
            $table->date('start_date')->nullable();
            $table->date('target_completion_date')->nullable();
            $table->date('actual_completion_date')->nullable();
            $table->text('site_address')->nullable();
            $table->string('district', 100)->nullable();
            $table->string('upazila', 100)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->enum('grid_type', ['single_phase', 'three_phase'])->nullable();
            $table->string('bpdb_division', 100)->nullable();
            $table->foreignId('project_manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'project_code']);
            $table->index(['organization_id', 'status', 'current_stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
