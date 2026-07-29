<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('invoice_payments')) {
            return;
        }

        Schema::table('invoice_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('invoice_payments', 'customer_id')) {
                $table->foreignId('customer_id')->nullable()->after('organization_id')->constrained('customers')->nullOnDelete();
            }
            if (! Schema::hasColumn('invoice_payments', 'project_id')) {
                $table->foreignId('project_id')->nullable()->after('customer_id')->constrained('projects')->nullOnDelete();
            }
            if (! Schema::hasColumn('invoice_payments', 'unallocated_amount')) {
                $table->decimal('unallocated_amount', 18, 4)->nullable()->after('amount');
            }
            if (! Schema::hasColumn('invoice_payments', 'client_request_id')) {
                $table->string('client_request_id', 120)->nullable()->after('notes');
            }
            if (! Schema::hasColumn('invoice_payments', 'parent_payment_id')) {
                $table->foreignId('parent_payment_id')->nullable()->after('invoice_id')->constrained('invoice_payments')->nullOnDelete();
            }
            // CoA debit account for receipt posting (Bank/Cash ledger). Distinct from bank_accounts FK.
            if (! Schema::hasColumn('invoice_payments', 'deposit_account_id')) {
                $table->foreignId('deposit_account_id')
                    ->nullable()
                    ->after('bank_account_id')
                    ->constrained('chart_of_accounts')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('invoice_payments', 'reversed_at')) {
                $table->timestamp('reversed_at')->nullable()->after('journal_entry_id');
            }
            if (! Schema::hasColumn('invoice_payments', 'reversed_by')) {
                $table->foreignId('reversed_by')->nullable()->after('reversed_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('invoice_payments', 'reversal_reason')) {
                $table->string('reversal_reason', 500)->nullable()->after('reversed_by');
            }
            if (! Schema::hasColumn('invoice_payments', 'reversal_journal_entry_id')) {
                $table->foreignId('reversal_journal_entry_id')
                    ->nullable()
                    ->after('reversal_reason')
                    ->constrained('journal_entries')
                    ->nullOnDelete();
            }
        });

        // Unique index for idempotent client retries (NULLs are distinct in PostgreSQL).
        if (Schema::hasColumn('invoice_payments', 'client_request_id') && ! $this->indexExists('invoice_payments_org_client_request_unique')) {
            Schema::table('invoice_payments', function (Blueprint $table) {
                $table->unique(['organization_id', 'client_request_id'], 'invoice_payments_org_client_request_unique');
            });
        }

        // Backfill customer_id from invoice where missing.
        if (Schema::hasColumn('invoice_payments', 'customer_id')) {
            DB::statement('
                UPDATE invoice_payments p
                SET customer_id = i.customer_id
                FROM invoices i
                WHERE p.invoice_id = i.id
                  AND p.customer_id IS NULL
            ');
        }

        if (Schema::hasColumn('invoice_payments', 'unallocated_amount')
            && Schema::hasColumn('invoice_payments', 'is_advance')) {
            DB::statement('
                UPDATE invoice_payments
                SET unallocated_amount = CASE
                    WHEN is_advance = true AND COALESCE(allocated_from_advance, false) = false THEN amount
                    ELSE 0
                END
                WHERE unallocated_amount IS NULL
            ');
        }

        // Allow unapplied advances without an invoice (PostgreSQL-safe, no doctrine/dbal change()).
        $nullable = DB::selectOne("
            SELECT is_nullable
            FROM information_schema.columns
            WHERE table_schema = current_schema()
              AND table_name = 'invoice_payments'
              AND column_name = 'invoice_id'
        ");
        if ($nullable && strtoupper((string) $nullable->is_nullable) === 'NO') {
            DB::statement('ALTER TABLE invoice_payments DROP CONSTRAINT IF EXISTS invoice_payments_invoice_id_foreign');
            DB::statement('ALTER TABLE invoice_payments ALTER COLUMN invoice_id DROP NOT NULL');
            DB::statement('
                ALTER TABLE invoice_payments
                ADD CONSTRAINT invoice_payments_invoice_id_foreign
                FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL
            ');
        }

        // Preserve bank_account_id → bank_accounts FK. Do NOT drop it or reuse the column as CoA.
        // Ensure the original FK still exists (noop if already present).
        if (! $this->foreignKeyExists('invoice_payments_bank_account_id_foreign')) {
            DB::statement('
                ALTER TABLE invoice_payments
                ADD CONSTRAINT invoice_payments_bank_account_id_foreign
                FOREIGN KEY (bank_account_id) REFERENCES bank_accounts(id) ON DELETE SET NULL
            ');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('invoice_payments')) {
            return;
        }

        Schema::table('invoice_payments', function (Blueprint $table) {
            if ($this->indexExists('invoice_payments_org_client_request_unique')) {
                $table->dropUnique('invoice_payments_org_client_request_unique');
            }

            foreach ([
                'reversal_journal_entry_id',
                'reversed_by',
                'deposit_account_id',
                'parent_payment_id',
                'project_id',
                'customer_id',
            ] as $fkCol) {
                if (Schema::hasColumn('invoice_payments', $fkCol)) {
                    $table->dropConstrainedForeignId($fkCol);
                }
            }

            foreach (['reversal_reason', 'reversed_at', 'client_request_id', 'unallocated_amount'] as $col) {
                if (Schema::hasColumn('invoice_payments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        // Restore invoice_id NOT NULL only when no null rows remain (safe rollback).
        $nullInvoices = (int) (DB::table('invoice_payments')->whereNull('invoice_id')->count());
        if ($nullInvoices === 0) {
            $nullable = DB::selectOne("
                SELECT is_nullable
                FROM information_schema.columns
                WHERE table_schema = current_schema()
                  AND table_name = 'invoice_payments'
                  AND column_name = 'invoice_id'
            ");
            if ($nullable && strtoupper((string) $nullable->is_nullable) === 'YES') {
                DB::statement('ALTER TABLE invoice_payments DROP CONSTRAINT IF EXISTS invoice_payments_invoice_id_foreign');
                DB::statement('ALTER TABLE invoice_payments ALTER COLUMN invoice_id SET NOT NULL');
                DB::statement('
                    ALTER TABLE invoice_payments
                    ADD CONSTRAINT invoice_payments_invoice_id_foreign
                    FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
                ');
            }
        }

        // bank_account_id FK to bank_accounts is left intact (original meaning preserved).
    }

    protected function indexExists(string $indexName): bool
    {
        return collect(DB::select(
            'SELECT 1 FROM pg_indexes WHERE schemaname = current_schema() AND indexname = ?',
            [$indexName]
        ))->isNotEmpty();
    }

    protected function foreignKeyExists(string $constraintName): bool
    {
        return collect(DB::select(
            "SELECT 1
             FROM information_schema.table_constraints
             WHERE table_schema = current_schema()
               AND table_name = 'invoice_payments'
               AND constraint_type = 'FOREIGN KEY'
               AND constraint_name = ?",
            [$constraintName]
        ))->isNotEmpty();
    }
};
