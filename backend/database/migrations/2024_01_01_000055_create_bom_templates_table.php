<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bom_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name');
            $table->enum('project_type', ['on_grid', 'off_grid', 'hybrid', 'pump', 'commercial'])->nullable();
            $table->decimal('capacity_kw_min', 12, 4)->nullable();
            $table->decimal('capacity_kw_max', 12, 4)->nullable();
            $table->json('items')->nullable();
            $table->decimal('estimated_cost', 18, 4)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bom_templates');
    }
};
