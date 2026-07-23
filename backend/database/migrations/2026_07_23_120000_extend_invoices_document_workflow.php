<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive invoice document-workflow actor timestamps.
 * Does not alter existing invoice amounts, journals, or statuses.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('invoices', 'submitted_by')) {
                $table->foreignId('submitted_by')->nullable()->after('created_by')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('invoices', 'submitted_at')) {
                $table->timestamp('submitted_at')->nullable()->after('submitted_by');
            }
            if (! Schema::hasColumn('invoices', 'approved_by')) {
                $table->foreignId('approved_by')->nullable()->after('submitted_at')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('invoices', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('approved_by');
            }
            if (! Schema::hasColumn('invoices', 'rejected_by')) {
                $table->foreignId('rejected_by')->nullable()->after('approved_at')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('invoices', 'rejected_at')) {
                $table->timestamp('rejected_at')->nullable()->after('rejected_by');
            }
            if (! Schema::hasColumn('invoices', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable()->after('rejected_at');
            }
            if (! Schema::hasColumn('invoices', 'posted_by')) {
                $table->foreignId('posted_by')->nullable()->after('posted_at')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('invoices', 'approved_project_name')) {
                $table->string('approved_project_name', 255)->nullable()->after('approved_quotation_reference');
            }
        });

        Schema::table('invoice_lines', function (Blueprint $table) {
            if (! Schema::hasColumn('invoice_lines', 'sort_order')) {
                $table->unsignedInteger('sort_order')->nullable()->after('line_number');
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            foreach ([
                'submitted_by', 'submitted_at', 'approved_by', 'approved_at',
                'rejected_by', 'rejected_at', 'rejection_reason', 'posted_by',
                'approved_project_name',
            ] as $column) {
                if (Schema::hasColumn('invoices', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('invoice_lines', function (Blueprint $table) {
            if (Schema::hasColumn('invoice_lines', 'sort_order')) {
                $table->dropColumn('sort_order');
            }
        });
    }
};
