<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installation_certificates', function (Blueprint $table) {
            $table->string('inverter_model_number')->default('')->after('module_model_number');
        });
    }

    public function down(): void
    {
        Schema::table('installation_certificates', function (Blueprint $table) {
            $table->dropColumn('inverter_model_number');
        });
    }
};
