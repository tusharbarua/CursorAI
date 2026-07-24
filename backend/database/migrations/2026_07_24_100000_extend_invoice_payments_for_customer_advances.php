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

        // Receipt posting stores chart_of_accounts.id (bank/cash), not bank_accounts.id.
        DB::statement('ALTER TABLE invoice_payments DROP CONSTRAINT IF EXISTS invoice_payments_bank_account_id_foreign');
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
            if (Schema::hasColumn('invoice_payments', 'client_request_id')) {
                $table->dropColumn('client_request_id');
            }
            foreach (['parent_payment_id', 'unallocated_amount', 'project_id', 'customer_id'] as $col) {
                if (Schema::hasColumn('invoice_payments', $col)) {
                    if (in_array($col, ['parent_payment_id', 'project_id', 'customer_id'], true)) {
                        $table->dropConstrainedForeignId($col);
                    } else {
                        $table->dropColumn($col);
                    }
                }
            }
        });
    }

    protected function indexExists(string $indexName): bool
    {
        return collect(DB::select(
            'SELECT 1 FROM pg_indexes WHERE schemaname = current_schema() AND indexname = ?',
            [$indexName]
        ))->isNotEmpty();
    }
};
