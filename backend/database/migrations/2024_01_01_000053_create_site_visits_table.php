<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('visit_date');
            $table->enum('visit_type', ['survey', 'installation', 'inspection', 'maintenance', 'commissioning', 'other'])->default('inspection');
            $table->foreignId('visited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('findings')->nullable();
            $table->json('photos')->nullable();
            $table->enum('status', ['scheduled', 'completed', 'cancelled'])->default('scheduled');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visits');
    }
};
