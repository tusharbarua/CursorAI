<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_note_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('credit_note_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_line_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('line_number')->default(1);
            $table->decimal('quantity', 18, 4)->default(0);
            $table->decimal('unit_price', 18, 4)->default(0);
            $table->decimal('vat_rate', 8, 4)->default(0);
            $table->decimal('subtotal', 18, 4)->default(0);
            $table->decimal('vat_amount', 18, 4)->default(0);
            $table->decimal('line_total', 18, 4)->default(0);
            $table->decimal('cogs_amount', 18, 4)->default(0);
            $table->foreignId('stock_movement_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('credit_notes', function (Blueprint $table) {
            $table->string('settlement', 30)->default('reduce_ar')->after('status');
            $table->foreignId('inventory_journal_entry_id')->nullable()->after('journal_entry_id')->constrained('journal_entries')->nullOnDelete();
        });

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('return_number', 30);
            $table->foreignId('vendor_bill_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('goods_received_note_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->date('return_date');
            $table->decimal('subtotal', 18, 4)->default(0);
            $table->decimal('vat_amount', 18, 4)->default(0);
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->string('settlement', 30)->default('reduce_ap');
            $table->text('reason')->nullable();
            $table->enum('status', ['draft', 'posted', 'cancelled'])->default('draft');
            $table->foreignId('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['organization_id', 'return_number']);
        });

        Schema::create('purchase_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grn_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('line_number')->default(1);
            $table->decimal('quantity', 18, 4)->default(0);
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->decimal('subtotal', 18, 4)->default(0);
            $table->decimal('vat_amount', 18, 4)->default(0);
            $table->decimal('line_total', 18, 4)->default(0);
            $table->foreignId('stock_movement_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('grn_items', function (Blueprint $table) {
            $table->decimal('quantity_returned', 18, 4)->default(0)->after('quantity_damaged');
            $table->decimal('quantity_billed', 18, 4)->default(0)->after('quantity_returned');
        });

        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->foreignId('bank_reconciliation_id')->nullable()->after('journal_entry_id')->constrained()->nullOnDelete();
        });

        Schema::table('bank_reconciliations', function (Blueprint $table) {
            $table->timestamp('reopened_at')->nullable()->after('reconciled_at');
            $table->foreignId('reopened_by')->nullable()->after('reopened_at')->constrained('users')->nullOnDelete();
            $table->text('reopen_reason')->nullable()->after('reopened_by');
        });

        Schema::create('bank_reconciliation_reopen_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bank_reconciliation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bank_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reopened_by')->constrained('users')->cascadeOnDelete();
            $table->text('reason');
            $table->timestamp('reopened_at');
            $table->json('snapshot')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE bank_reconciliations DROP CONSTRAINT IF EXISTS bank_reconciliations_status_check");
            DB::statement("ALTER TABLE bank_reconciliations ADD CONSTRAINT bank_reconciliations_status_check CHECK (status IN ('draft', 'in_progress', 'completed', 'reopened'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_reconciliation_reopen_audits');

        Schema::table('bank_reconciliations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reopened_by');
            $table->dropColumn(['reopened_at', 'reopen_reason']);
        });

        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bank_reconciliation_id');
        });

        Schema::table('grn_items', function (Blueprint $table) {
            $table->dropColumn(['quantity_returned', 'quantity_billed']);
        });

        Schema::dropIfExists('purchase_return_lines');
        Schema::dropIfExists('purchase_returns');

        Schema::table('credit_notes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('inventory_journal_entry_id');
            $table->dropColumn('settlement');
        });

        Schema::dropIfExists('credit_note_lines');
    }
};
