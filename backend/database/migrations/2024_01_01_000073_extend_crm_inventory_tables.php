<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('contact_person')->nullable()->after('name');
            $table->string('trade_license', 50)->nullable()->after('nid_number');
            $table->text('site_address')->nullable()->after('shipping_address');
            $table->string('lead_source', 50)->nullable()->after('customer_type');
            $table->foreignId('assigned_sales_engineer_id')->nullable()->after('lead_source')
                ->constrained('users')->nullOnDelete();
            $table->decimal('opening_balance', 18, 4)->default(0)->after('credit_limit');
            $table->text('notes')->nullable()->after('metadata');
            $table->enum('status', ['active', 'inactive', 'prospect', 'blocked'])->default('active')->after('notes');
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('contact_person')->nullable()->after('name');
            $table->json('product_categories')->nullable()->after('address');
            $table->unsignedSmallInteger('payment_terms_days')->default(30)->after('payment_terms');
            $table->json('bank_details')->nullable()->after('payment_terms_days');
            $table->decimal('opening_balance', 18, 4)->default(0)->after('bank_details');
            $table->text('notes')->nullable()->after('opening_balance');
            $table->enum('status', ['active', 'inactive', 'blocked'])->default('active')->after('notes');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('qr_code')->nullable()->after('barcode');
            $table->decimal('minimum_stock', 18, 4)->default(0)->after('reorder_level');
            $table->string('tax_category', 30)->default('standard')->after('vat_rate');
            $table->foreignId('default_supplier_id')->nullable()->after('inventory_account_id')
                ->constrained('suppliers')->nullOnDelete();
            $table->unsignedSmallInteger('warranty_months')->nullable()->after('wattage');
            $table->decimal('capacity', 12, 4)->nullable()->after('warranty_months');
            $table->decimal('voltage', 12, 4)->nullable()->after('capacity');
            $table->decimal('current_rating', 12, 4)->nullable()->after('voltage');
            $table->string('image_path')->nullable()->after('specifications');
            $table->string('datasheet_path')->nullable()->after('image_path');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('journal_entry_id')->nullable()->after('reference_id')
                ->constrained('journal_entries')->nullOnDelete();
            $table->string('batch_number', 50)->nullable()->after('notes');
            $table->string('serial_number', 100)->nullable()->after('batch_number');
        });

        Schema::table('stock_transfers', function (Blueprint $table) {
            $table->foreignId('approved_by')->nullable()->after('created_by')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
        });
    }

    public function down(): void
    {
        Schema::table('stock_transfers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn('approved_at');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('journal_entry_id');
            $table->dropColumn(['batch_number', 'serial_number']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_supplier_id');
            $table->dropColumn([
                'qr_code', 'minimum_stock', 'tax_category', 'warranty_months',
                'capacity', 'voltage', 'current_rating', 'image_path', 'datasheet_path',
            ]);
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn([
                'contact_person', 'product_categories', 'payment_terms_days',
                'bank_details', 'opening_balance', 'notes', 'status',
            ]);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_sales_engineer_id');
            $table->dropColumn([
                'contact_person', 'trade_license', 'site_address', 'lead_source',
                'opening_balance', 'notes', 'status',
            ]);
        });
    }
};
