<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_surveys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('survey_number', 30);
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable();
            $table->date('survey_date');
            $table->string('surveyor_name')->nullable();
            $table->foreignId('surveyor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('site_address')->nullable();
            $table->string('district', 100)->nullable();
            $table->decimal('roof_area_sqm', 12, 4)->nullable();
            $table->enum('roof_type', ['rcc', 'tin', 'tile', 'ground', 'other'])->nullable();
            $table->decimal('available_area_sqm', 12, 4)->nullable();
            $table->decimal('recommended_capacity_kw', 12, 4)->nullable();
            $table->decimal('shading_percentage', 8, 4)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->enum('grid_connection', ['single_phase', 'three_phase', 'none'])->nullable();
            $table->json('findings')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'survey_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_surveys');
    }
};
