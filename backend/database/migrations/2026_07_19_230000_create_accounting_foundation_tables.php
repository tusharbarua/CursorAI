<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_account_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('mapping_key', 64);
            $table->foreignId('chart_of_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->boolean('is_required')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'mapping_key'], 'acct_map_org_key_unique');
            $table->index(['organization_id']);
        });

        Schema::create('tax_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name');
            $table->string('treatment', 30);
            $table->decimal('rate', 8, 4)->default(0);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->boolean('applies_to_sales')->default(true);
            $table->boolean('applies_to_purchases')->default(true);
            $table->decimal('recoverable_percent', 8, 4)->default(100);
            $table->foreignId('output_vat_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            $table->foreignId('input_vat_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'code'], 'tax_codes_org_code_unique');
            $table->index(['organization_id', 'treatment', 'is_active']);
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('source_type', 80);
            $table->unsignedBigInteger('source_id');
            $table->string('target_type', 80);
            $table->unsignedBigInteger('target_id');
            $table->decimal('allocated_amount', 20, 4);
            $table->decimal('reversed_amount', 20, 4)->default(0);
            $table->date('allocation_date');
            $table->string('currency', 3)->default('BDT');
            $table->decimal('exchange_rate', 18, 8)->default(1);
            $table->foreignId('allocated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'source_type', 'source_id'], 'pay_alloc_source_idx');
            $table->index(['organization_id', 'target_type', 'target_id'], 'pay_alloc_target_idx');
            $table->index(['organization_id', 'allocation_date']);
        });

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->string('idempotency_key', 120)->nullable()->after('reversed_journal_entry_id');
            $table->date('posting_date')->nullable()->after('entry_date');
            $table->string('source_type', 80)->nullable()->after('reference_id');
            $table->unsignedBigInteger('source_id')->nullable()->after('source_type');
            $table->string('source_document_number', 60)->nullable()->after('source_id');
        });

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->unique(['organization_id', 'idempotency_key'], 'journal_entries_org_idempotency_unique');
            $table->index(['organization_id', 'source_type', 'source_id'], 'journal_entries_source_idx');
        });

        Schema::table('journal_entry_lines', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('project_code')->constrained('customers')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->after('customer_id')->constrained('suppliers')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->after('supplier_id')->constrained('projects')->nullOnDelete();
            $table->foreignId('tax_code_id')->nullable()->after('project_id')->constrained('tax_codes')->nullOnDelete();
            $table->string('tax_treatment', 30)->nullable()->after('tax_code_id');
            $table->decimal('tax_rate', 8, 4)->nullable()->after('tax_treatment');
            $table->decimal('taxable_amount', 20, 4)->nullable()->after('tax_rate');
            $table->decimal('tax_amount', 20, 4)->nullable()->after('taxable_amount');
        });

        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (! Schema::hasColumn('invoices', 'document_status')) {
                    $table->string('document_status', 30)->nullable()->after('status');
                }
                if (! Schema::hasColumn('invoices', 'payment_status')) {
                    $table->string('payment_status', 30)->nullable()->after('document_status');
                }
                if (! Schema::hasColumn('invoices', 'tax_code_id')) {
                    $table->foreignId('tax_code_id')->nullable()->after('vat_inclusive')->constrained('tax_codes')->nullOnDelete();
                }
                if (! Schema::hasColumn('invoices', 'tax_treatment')) {
                    $table->string('tax_treatment', 30)->nullable()->after('tax_code_id');
                }
            });

            DB::statement("
                UPDATE invoices SET
                    document_status = CASE
                        WHEN status IN ('draft') THEN 'draft'
                        WHEN status IN ('cancelled') THEN 'cancelled'
                        WHEN status IN ('refunded') THEN 'voided'
                        ELSE 'posted'
                    END,
                    payment_status = CASE
                        WHEN status IN ('draft', 'cancelled') THEN 'not_applicable'
                        WHEN status IN ('paid') THEN 'paid'
                        WHEN status IN ('partial') THEN 'partially_paid'
                        WHEN status IN ('overdue') THEN 'unpaid'
                        WHEN status IN ('refunded') THEN 'refunded'
                        WHEN COALESCE(balance_amount, 0) <= 0 AND COALESCE(paid_amount, 0) > 0 THEN 'paid'
                        WHEN COALESCE(paid_amount, 0) > 0 THEN 'partially_paid'
                        ELSE 'unpaid'
                    END
                WHERE document_status IS NULL OR payment_status IS NULL
            ");
        }

        if (Schema::hasTable('bank_accounts') && ! Schema::hasColumn('bank_accounts', 'chart_of_account_id')) {
            Schema::table('bank_accounts', function (Blueprint $table) {
                // Existing column is account_id; add explicit alias column only if missing naming clarity.
                // Keep account_id as CoA link; chart_of_account_id mirrors it for new code.
                $table->foreignId('chart_of_account_id')->nullable()->after('account_id')->constrained('chart_of_accounts')->nullOnDelete();
            });
            DB::statement('UPDATE bank_accounts SET chart_of_account_id = account_id WHERE chart_of_account_id IS NULL AND account_id IS NOT NULL');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bank_accounts') && Schema::hasColumn('bank_accounts', 'chart_of_account_id')) {
            Schema::table('bank_accounts', function (Blueprint $table) {
                $table->dropConstrainedForeignId('chart_of_account_id');
            });
        }

        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (Schema::hasColumn('invoices', 'tax_code_id')) {
                    $table->dropConstrainedForeignId('tax_code_id');
                }
                foreach (['tax_treatment', 'payment_status', 'document_status'] as $col) {
                    if (Schema::hasColumn('invoices', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::table('journal_entry_lines', function (Blueprint $table) {
            foreach (['tax_code_id', 'project_id', 'supplier_id', 'customer_id'] as $col) {
                if (Schema::hasColumn('journal_entry_lines', $col)) {
                    $table->dropConstrainedForeignId($col);
                }
            }
            foreach (['tax_amount', 'taxable_amount', 'tax_rate', 'tax_treatment'] as $col) {
                if (Schema::hasColumn('journal_entry_lines', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropUnique('journal_entries_org_idempotency_unique');
            $table->dropIndex('journal_entries_source_idx');
            foreach (['source_document_number', 'source_id', 'source_type', 'posting_date', 'idempotency_key'] as $col) {
                if (Schema::hasColumn('journal_entries', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('tax_codes');
        Schema::dropIfExists('accounting_account_mappings');
    }
};
