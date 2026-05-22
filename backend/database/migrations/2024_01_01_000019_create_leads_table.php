<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('lead_number', 30);
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('contact_name');
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('source', 50)->nullable();
            $table->enum('stage', ['new', 'contacted', 'qualified', 'proposal', 'negotiation', 'won', 'lost'])->default('new');
            $table->enum('project_type', ['on_grid', 'off_grid', 'hybrid', 'pump', 'commercial'])->nullable();
            $table->decimal('estimated_capacity_kw', 12, 4)->nullable();
            $table->decimal('estimated_value', 18, 4)->nullable();
            $table->string('district', 100)->nullable();
            $table->text('address')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->date('expected_close_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->foreignId('converted_project_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'lead_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
