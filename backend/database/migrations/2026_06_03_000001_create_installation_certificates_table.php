<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installation_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('certificate_number', 50);
            $table->string('status', 30)->default('issued');
            $table->string('customer_name');
            $table->text('customer_address');
            $table->decimal('pv_module_size_wp', 12, 4);
            $table->unsignedInteger('pv_module_count');
            $table->string('module_model_number');
            $table->decimal('installed_dc_capacity_wp', 14, 4);
            $table->decimal('inverter_ac_capacity_kw', 12, 4);
            $table->unsignedInteger('inverter_count');
            $table->decimal('total_ac_capacity_kw', 12, 4);
            $table->date('installation_date');
            $table->decimal('latitude', 10, 6)->nullable();
            $table->decimal('longitude', 10, 6)->nullable();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'certificate_number']);
            $table->index(['organization_id', 'installation_date']);
            $table->index(['organization_id', 'customer_name']);
            $table->index(['organization_id', 'module_model_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installation_certificates');
    }
};
