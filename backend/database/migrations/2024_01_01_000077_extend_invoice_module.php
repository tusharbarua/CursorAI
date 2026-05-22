<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('quotation_id')->nullable()->after('sales_order_id')->constrained()->nullOnDelete();
            $table->foreignId('parent_invoice_id')->nullable()->after('quotation_id')->constrained('invoices')->nullOnDelete();
            $table->unsignedSmallInteger('revision_number')->default(1)->after('invoice_number');
            $table->enum('invoice_type', [
                'standard', 'progress', 'advance', 'final', 'credit_note', 'debit_note',
            ])->default('standard')->after('revision_number');
            $table->string('billing_milestone', 50)->nullable()->after('invoice_type');
            $table->foreignId('quotation_template_id')->nullable()->after('project_id')
                ->constrained('quotation_templates')->nullOnDelete();
            $table->string('verification_code', 32)->nullable()->after('journal_entry_id');
            $table->timestamp('posted_at')->nullable()->after('verification_code');
            $table->timestamp('sent_at')->nullable()->after('posted_at');
            $table->foreignId('delivery_challan_id')->nullable()->after('sent_at');
            $table->foreignId('credit_note_id')->nullable()->after('delivery_challan_id');
            $table->foreignId('debit_note_id')->nullable()->after('credit_note_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE invoices DROP CONSTRAINT IF EXISTS invoices_status_check");
            DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_status_check CHECK (status::text = ANY (ARRAY['draft'::text, 'unpaid'::text, 'partial'::text, 'paid'::text, 'overdue'::text, 'cancelled'::text, 'refunded'::text, 'posted'::text]))");
        }

        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->decimal('discount_amount', 18, 4)->default(0)->after('unit_price');
            $table->string('billing_category', 30)->nullable()->after('line_total')
                ->comment('material, installation, milestone, amc, net_metering');
        });

        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->boolean('is_advance')->default(false)->after('amount');
            $table->boolean('allocated_from_advance')->default(false)->after('is_advance');
            $table->string('receipt_number', 30)->nullable()->after('payment_number');
        });

        Schema::create('invoice_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version_number');
            $table->json('snapshot');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('change_summary')->nullable();
            $table->timestamps();
            $table->unique(['invoice_id', 'version_number']);
        });

        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('credit_note_number', 30);
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('credit_date');
            $table->decimal('subtotal', 18, 4)->default(0);
            $table->decimal('vat_amount', 18, 4)->default(0);
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->text('reason')->nullable();
            $table->enum('status', ['draft', 'posted', 'cancelled'])->default('draft');
            $table->foreignId('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['organization_id', 'credit_note_number']);
        });

        Schema::create('debit_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('debit_note_number', 30);
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('debit_date');
            $table->decimal('subtotal', 18, 4)->default(0);
            $table->decimal('vat_amount', 18, 4)->default(0);
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->text('reason')->nullable();
            $table->enum('status', ['draft', 'posted', 'cancelled'])->default('draft');
            $table->foreignId('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['organization_id', 'debit_note_number']);
        });

        Schema::table('delivery_challans', function (Blueprint $table) {
            $table->foreignId('invoice_id')->nullable()->after('project_id')->constrained()->nullOnDelete();
            $table->foreignId('quotation_id')->nullable()->after('invoice_id')->constrained()->nullOnDelete();
            $table->string('received_by_name')->nullable()->after('driver_name');
            $table->timestamp('delivered_at')->nullable()->after('dispatched_by');
            $table->text('signature_notes')->nullable()->after('delivered_at');
        });

        Schema::create('delivery_challan_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('delivery_challan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('line_number')->default(1);
            $table->string('description');
            $table->decimal('quantity', 18, 4)->default(1);
            $table->string('unit', 20)->default('pcs');
            $table->string('serial_number')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_challan_lines');
        Schema::table('delivery_challans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invoice_id');
            $table->dropConstrainedForeignId('quotation_id');
            $table->dropColumn(['received_by_name', 'delivered_at', 'signature_notes']);
        });
        Schema::dropIfExists('debit_notes');
        Schema::dropIfExists('credit_notes');
        Schema::dropIfExists('invoice_versions');
        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->dropColumn(['is_advance', 'allocated_from_advance', 'receipt_number']);
        });
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->dropColumn(['discount_amount', 'billing_category']);
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quotation_id');
            $table->dropConstrainedForeignId('parent_invoice_id');
            $table->dropConstrainedForeignId('quotation_template_id');
            $table->dropColumn([
                'revision_number', 'invoice_type', 'billing_milestone', 'verification_code',
                'posted_at', 'sent_at', 'delivery_challan_id', 'credit_note_id', 'debit_note_id',
            ]);
        });
    }
};
