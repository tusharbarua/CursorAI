<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->text('payment_terms')->nullable()->after('payment_terms_days');
            $table->string('verification_code', 32)->nullable()->after('sent_at');
        });

        DB::table('purchase_orders')
            ->whereNull('verification_code')
            ->orderBy('id')
            ->each(function ($po) {
                DB::table('purchase_orders')
                    ->where('id', $po->id)
                    ->update(['verification_code' => strtoupper(substr(md5((string) $po->id . '-' . $po->po_number), 0, 12))]);
            });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['payment_terms', 'verification_code']);
        });
    }
};
