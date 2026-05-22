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
            $table->unsignedSmallInteger('revision_number')->default(1)->after('po_number');
            $table->foreignId('parent_po_id')->nullable()->after('revision_number')->constrained('purchase_orders')->nullOnDelete();
            $table->foreignId('rfq_id')->nullable()->after('purchase_request_id')->constrained()->nullOnDelete();
            $table->foreignId('supplier_quotation_id')->nullable()->after('rfq_id');
            $table->foreignId('warehouse_id')->nullable()->after('project_id')->constrained()->nullOnDelete();
            $table->foreignId('quotation_template_id')->nullable()->after('warehouse_id')
                ->constrained('quotation_templates')->nullOnDelete();
            $table->decimal('discount_amount', 18, 4)->default(0)->after('subtotal');
            $table->boolean('vat_inclusive')->default(false)->after('vat_rate');
            $table->string('vat_type', 20)->default('standard')->after('vat_inclusive');
            $table->string('delivery_address')->nullable()->after('expected_delivery_date');
            $table->unsignedSmallInteger('payment_terms_days')->nullable()->after('delivery_address');
            $table->json('delivery_schedule')->nullable()->after('payment_terms_days');
            $table->text('internal_notes')->nullable()->after('terms');
            $table->foreignId('approved_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->timestamp('sent_at')->nullable()->after('approved_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE purchase_orders DROP CONSTRAINT IF EXISTS purchase_orders_status_check");
            DB::statement("ALTER TABLE purchase_orders ADD CONSTRAINT purchase_orders_status_check CHECK (status::text = ANY (ARRAY['draft'::text, 'pending_approval'::text, 'approved'::text, 'sent'::text, 'partial_received'::text, 'received'::text, 'closed'::text, 'cancelled'::text]))");
        }

        Schema::table('purchase_order_lines', function (Blueprint $table) {
            $table->foreignId('warehouse_id')->nullable()->after('purchase_order_id')->constrained()->nullOnDelete();
            $table->date('expected_delivery_date')->nullable()->after('unit');
            $table->decimal('discount_amount', 18, 4)->default(0)->after('unit_price');
            $table->unsignedSmallInteger('warranty_months')->nullable()->after('line_total');
            $table->string('warranty_terms')->nullable()->after('warranty_months');
            $table->string('procurement_category', 30)->nullable()->after('warranty_terms')
                ->comment('panel, inverter, structure, cable, amc');
            $table->foreignId('project_id')->nullable()->after('procurement_category')->constrained()->nullOnDelete();
        });

        Schema::create('purchase_order_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('action', ['submitted', 'approved', 'rejected', 'revision_requested', 'sent']);
            $table->enum('approval_level', ['procurement', 'finance', 'director'])->nullable();
            $table->text('comments')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_order_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version_number');
            $table->json('snapshot');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('change_summary')->nullable();
            $table->timestamps();
            $table->unique(['purchase_order_id', 'version_number']);
        });

        Schema::create('supplier_quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('quotation_number', 30);
            $table->foreignId('rfq_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('purchase_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->date('quotation_date');
            $table->date('valid_until')->nullable();
            $table->unsignedSmallInteger('delivery_days')->nullable();
            $table->unsignedSmallInteger('warranty_months')->nullable();
            $table->unsignedSmallInteger('payment_terms_days')->nullable();
            $table->decimal('subtotal', 18, 4)->default(0);
            $table->decimal('vat_rate', 8, 4)->default(15.0000);
            $table->decimal('vat_amount', 18, 4)->default(0);
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->boolean('vat_inclusive')->default(false);
            $table->decimal('recommendation_score', 8, 2)->nullable();
            $table->enum('status', ['draft', 'received', 'shortlisted', 'selected', 'rejected'])->default('received');
            $table->boolean('is_selected')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['organization_id', 'quotation_number']);
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreign('supplier_quotation_id')->references('id')->on('supplier_quotations')->nullOnDelete();
        });

        Schema::create('supplier_quotation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_quotation_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_number')->default(1);
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('quantity', 18, 4)->default(1);
            $table->string('unit', 20)->default('pcs');
            $table->decimal('unit_price', 18, 4)->default(0);
            $table->decimal('vat_rate', 8, 4)->default(15.0000);
            $table->decimal('vat_amount', 18, 4)->default(0);
            $table->decimal('line_total', 18, 4)->default(0);
            $table->timestamps();
        });

        Schema::table('goods_received_notes', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('purchase_order_id')->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->after('supplier_id')->constrained()->nullOnDelete();
            $table->foreignId('vendor_bill_id')->nullable()->after('project_id');
            $table->text('inspection_notes')->nullable()->after('notes');
        });

        Schema::create('grn_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('goods_received_note_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_line_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('line_number')->default(1);
            $table->string('description');
            $table->decimal('quantity_received', 18, 4)->default(0);
            $table->decimal('quantity_damaged', 18, 4)->default(0);
            $table->string('unit', 20)->default('pcs');
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->decimal('vat_amount', 18, 4)->default(0);
            $table->string('batch_number')->nullable();
            $table->string('serial_number')->nullable();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->text('inspection_notes')->nullable();
            $table->timestamps();
        });

        Schema::table('vendor_bills', function (Blueprint $table) {
            $table->foreignId('goods_received_note_id')->nullable()->after('purchase_order_id')->constrained()->nullOnDelete();
            $table->boolean('vat_inclusive')->default(false)->after('vat_rate');
            $table->foreignId('created_by')->nullable()->after('journal_entry_id')->constrained('users')->nullOnDelete();
        });

        Schema::create('vendor_bill_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_bill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grn_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('line_number')->default(1);
            $table->string('description');
            $table->decimal('quantity', 18, 4)->default(1);
            $table->string('unit', 20)->default('pcs');
            $table->decimal('unit_price', 18, 4)->default(0);
            $table->decimal('vat_rate', 8, 4)->default(15.0000);
            $table->decimal('vat_amount', 18, 4)->default(0);
            $table->decimal('line_total', 18, 4)->default(0);
            $table->timestamps();
        });

        Schema::table('vendor_bill_payments', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('vendor_bill_id')->constrained()->nullOnDelete();
            $table->boolean('is_advance')->default(false)->after('amount');
            $table->boolean('allocated_from_advance')->default(false)->after('is_advance');
            $table->string('receipt_number', 30)->nullable()->after('payment_number');
        });

        Schema::table('rfq_responses', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_months')->nullable()->after('delivery_days');
            $table->unsignedSmallInteger('payment_terms_days')->nullable()->after('warranty_months');
            $table->decimal('recommendation_score', 8, 2)->nullable()->after('payment_terms_days');
        });

        Schema::table('goods_received_notes', function (Blueprint $table) {
            $table->foreign('vendor_bill_id')->references('id')->on('vendor_bills')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('rfq_responses', function (Blueprint $table) {
            $table->dropColumn(['warranty_months', 'payment_terms_days', 'recommendation_score']);
        });
        Schema::table('vendor_bill_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
            $table->dropColumn(['is_advance', 'allocated_from_advance', 'receipt_number']);
        });
        Schema::dropIfExists('vendor_bill_lines');
        Schema::table('vendor_bills', function (Blueprint $table) {
            $table->dropConstrainedForeignId('goods_received_note_id');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('vat_inclusive');
        });
        Schema::dropIfExists('grn_items');
        Schema::table('goods_received_notes', function (Blueprint $table) {
            $table->dropForeign(['vendor_bill_id']);
            $table->dropConstrainedForeignId('supplier_id');
            $table->dropConstrainedForeignId('project_id');
            $table->dropColumn('inspection_notes');
        });
        Schema::dropIfExists('supplier_quotation_lines');
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['supplier_quotation_id']);
        });
        Schema::dropIfExists('supplier_quotations');
        Schema::dropIfExists('purchase_order_versions');
        Schema::dropIfExists('purchase_order_approvals');
        Schema::table('purchase_order_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warehouse_id');
            $table->dropConstrainedForeignId('project_id');
            $table->dropColumn([
                'expected_delivery_date', 'discount_amount', 'warranty_months',
                'warranty_terms', 'procurement_category',
            ]);
        });
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_po_id');
            $table->dropConstrainedForeignId('rfq_id');
            $table->dropConstrainedForeignId('warehouse_id');
            $table->dropConstrainedForeignId('quotation_template_id');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn([
                'revision_number', 'supplier_quotation_id', 'discount_amount', 'vat_inclusive',
                'vat_type', 'delivery_address', 'payment_terms_days', 'delivery_schedule',
                'internal_notes', 'approved_at', 'sent_at',
            ]);
        });
    }
};
