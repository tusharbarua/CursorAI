<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('quotations', 'guest_name')) {
            Schema::table('quotations', function (Blueprint $table) {
                $table->string('guest_name')->nullable()->after('customer_id');
                $table->string('guest_email')->nullable()->after('guest_name');
                $table->string('guest_phone', 30)->nullable()->after('guest_email');
                $table->text('guest_address')->nullable()->after('guest_phone');
                $table->boolean('is_guest_customer')->default(false)->after('guest_address');
            });
        }

        if (! Schema::hasColumn('quotations', 'vat_enabled')) {
            Schema::table('quotations', function (Blueprint $table) {
                $table->boolean('vat_enabled')->default(true)->after('vat_inclusive');
            });
        }

        if (! Schema::hasColumn('quotations', 'validity_days')) {
            Schema::table('quotations', function (Blueprint $table) {
                $table->unsignedSmallInteger('validity_days')->default(20)->after('valid_until');
            });
        }

        if (DB::getDriverName() === 'pgsql') {
            $nullable = DB::selectOne("
                SELECT is_nullable
                FROM information_schema.columns
                WHERE table_schema = current_schema()
                  AND table_name = 'quotations'
                  AND column_name = 'customer_id'
            ");

            if ($nullable && $nullable->is_nullable === 'NO') {
                DB::statement('ALTER TABLE quotations ALTER COLUMN customer_id DROP NOT NULL');
            }
        }
    }

    public function down(): void
    {
        // Non-destructive rollback omitted — prior migrations manage column removal.
    }
};
