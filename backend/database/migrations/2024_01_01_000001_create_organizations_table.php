<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('legal_name')->nullable();
            $table->string('tin_number', 20)->nullable()->comment('Bangladesh TIN');
            $table->string('bin_number', 20)->nullable()->comment('Bangladesh BIN');
            $table->string('trade_license', 50)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('country', 2)->default('BD');
            $table->string('currency', 3)->default('BDT');
            $table->decimal('default_vat_rate', 8, 4)->default(15.0000);
            $table->string('logo_path')->nullable();
            $table->string('timezone')->default('Asia/Dhaka');
            $table->string('locale', 10)->default('en');
            $table->boolean('is_active')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
