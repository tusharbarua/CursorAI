<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->string('serial_number');
            $table->enum('status', ['available', 'reserved', 'issued', 'installed', 'damaged', 'returned'])->default('available');
            $table->foreignId('project_id')->nullable();
            $table->date('warranty_start')->nullable();
            $table->date('warranty_end')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'serial_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_serials');
    }
};
