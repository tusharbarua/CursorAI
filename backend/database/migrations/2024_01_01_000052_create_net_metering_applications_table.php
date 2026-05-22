<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('net_metering_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('application_number', 50)->nullable();
            $table->enum('status', ['draft', 'submitted', 'survey', 'approved', 'installed', 'commissioned', 'rejected'])->default('draft');
            $table->string('bpdb_division', 100)->nullable();
            $table->string('pdb_zone', 100)->nullable();
            $table->decimal('applied_capacity_kw', 12, 4)->nullable();
            $table->decimal('approved_capacity_kw', 12, 4)->nullable();
            $table->date('submitted_date')->nullable();
            $table->date('approval_date')->nullable();
            $table->date('commissioning_date')->nullable();
            $table->string('meter_number', 50)->nullable();
            $table->json('documents_checklist')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('net_metering_applications');
    }
};
