<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive invoice billing fields for approved-quotation linkage,
 * VAT pricing modes, work orders, and line amount overrides.
 * Does not backfill historical quotation references.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('invoices', 'approved_quotation_version_id')) {
                $table->foreignId('approved_quotation_version_id')->nullable()->after('quotation_id')
                    ->constrained('quotation_versions')->nullOnDelete();
            }
            if (! Schema::hasColumn('invoices', 'approved_quotation_reference')) {
                $table->string('approved_quotation_reference', 50)->nullable()->after('approved_quotation_version_id');
            }
            if (! Schema::hasColumn('invoices', 'approved_quotation_date')) {
                $table->date('approved_quotation_date')->nullable()->after('approved_quotation_reference');
            }
            if (! Schema::hasColumn('invoices', 'approved_contract_value')) {
                $table->decimal('approved_contract_value', 18, 4)->nullable()->after('approved_quotation_date');
            }
            if (! Schema::hasColumn('invoices', 'previously_invoiced_at_creation')) {
                $table->decimal('previously_invoiced_at_creation', 18, 4)->nullable()->after('approved_contract_value');
            }
            if (! Schema::hasColumn('invoices', 'remaining_billable_at_creation')) {
                $table->decimal('remaining_billable_at_creation', 18, 4)->nullable()->after('previously_invoiced_at_creation');
            }
            if (! Schema::hasColumn('invoices', 'vat_pricing_mode')) {
                $table->string('vat_pricing_mode', 20)->nullable()->after('vat_inclusive')
                    ->comment('exclusive|inclusive|zero');
            }
            if (! Schema::hasColumn('invoices', 'work_order_reference')) {
                $table->string('work_order_reference', 100)->nullable()->after('billing_milestone');
            }
            if (! Schema::hasColumn('invoices', 'work_order_date')) {
                $table->date('work_order_date')->nullable()->after('work_order_reference');
            }
            if (! Schema::hasColumn('invoices', 'invoice_billing_type')) {
                $table->string('invoice_billing_type', 30)->nullable()->after('invoice_type')
                    ->comment('full|partial|final|detailed|adhoc');
            }
            if (! Schema::hasColumn('invoices', 'over_invoice_override_reason')) {
                $table->text('over_invoice_override_reason')->nullable()->after('notes');
            }
            if (! Schema::hasColumn('invoices', 'over_invoice_override_by')) {
                $table->foreignId('over_invoice_override_by')->nullable()->after('over_invoice_override_reason')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('invoices', 'over_invoice_override_at')) {
                $table->timestamp('over_invoice_override_at')->nullable()->after('over_invoice_override_by');
            }
            if (! Schema::hasColumn('invoices', 'vat_mode_override_reason')) {
                $table->text('vat_mode_override_reason')->nullable()->after('over_invoice_override_at');
            }
            if (! Schema::hasColumn('invoices', 'cancelled_reason')) {
                $table->text('cancelled_reason')->nullable()->after('vat_mode_override_reason');
            }
            if (! Schema::hasColumn('invoices', 'cancelled_by')) {
                $table->foreignId('cancelled_by')->nullable()->after('cancelled_reason')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('invoices', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('cancelled_by');
            }
        });

        Schema::table('invoice_lines', function (Blueprint $table) {
            if (! Schema::hasColumn('invoice_lines', 'manual_amount_override')) {
                $table->boolean('manual_amount_override')->default(false)->after('billing_category');
            }
            if (! Schema::hasColumn('invoice_lines', 'calculated_line_total')) {
                $table->decimal('calculated_line_total', 18, 4)->nullable()->after('manual_amount_override');
            }
            if (! Schema::hasColumn('invoice_lines', 'override_line_total')) {
                $table->decimal('override_line_total', 18, 4)->nullable()->after('calculated_line_total');
            }
            if (! Schema::hasColumn('invoice_lines', 'override_reason')) {
                $table->string('override_reason', 500)->nullable()->after('override_line_total');
            }
            if (! Schema::hasColumn('invoice_lines', 'override_by')) {
                $table->foreignId('override_by')->nullable()->after('override_reason')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('invoice_lines', 'override_at')) {
                $table->timestamp('override_at')->nullable()->after('override_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoice_lines', function (Blueprint $table) {
            foreach ([
                'override_at', 'override_by', 'override_reason', 'override_line_total',
                'calculated_line_total', 'manual_amount_override',
            ] as $col) {
                if (Schema::hasColumn('invoice_lines', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('invoices', function (Blueprint $table) {
            foreach ([
                'cancelled_at', 'cancelled_by', 'cancelled_reason', 'vat_mode_override_reason',
                'over_invoice_override_at', 'over_invoice_override_by', 'over_invoice_override_reason',
                'invoice_billing_type', 'work_order_date', 'work_order_reference', 'vat_pricing_mode',
                'remaining_billable_at_creation', 'previously_invoiced_at_creation', 'approved_contract_value',
                'approved_quotation_date', 'approved_quotation_reference', 'approved_quotation_version_id',
            ] as $col) {
                if (Schema::hasColumn('invoices', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
