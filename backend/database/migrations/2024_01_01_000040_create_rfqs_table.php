<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rfqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('rfq_number', 30);
            $table->foreignId('purchase_request_id')->nullable()->constrained()->nullOnDelete();
            $table->date('rfq_date');
            $table->date('closing_date')->nullable();
            $table->enum('status', ['draft', 'sent', 'closed', 'awarded', 'cancelled'])->default('draft');
            $table->text('terms')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'rfq_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rfqs');
    }
};
