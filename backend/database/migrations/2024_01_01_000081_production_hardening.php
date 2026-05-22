<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<array{0: string, 1: list<string>}> */
    protected array $indexes = [
        ['invoices', ['organization_id', 'project_id', 'customer_id', 'created_at']],
        ['invoice_payments', ['organization_id', 'invoice_id', 'created_at']],
        ['purchase_orders', ['organization_id', 'supplier_id', 'project_id', 'created_at']],
        ['goods_received_notes', ['organization_id', 'purchase_order_id', 'created_at']],
        ['vendor_bills', ['organization_id', 'supplier_id', 'created_at']],
        ['projects', ['organization_id', 'customer_id', 'created_at']],
        ['documents', ['organization_id', 'project_id', 'customer_id', 'created_at']],
        ['journal_entries', ['organization_id', 'created_at']],
        ['journal_entry_lines', ['journal_entry_id', 'account_id']],
        ['customers', ['organization_id', 'created_at']],
        ['suppliers', ['organization_id', 'created_at']],
        ['quotations', ['organization_id', 'customer_id', 'created_at']],
        ['stock_movements', ['organization_id', 'product_id', 'created_at']],
        ['audit_logs', ['organization_id', 'user_id', 'created_at']],
    ];

    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->unsignedBigInteger('storage_quota_bytes')->default(10737418240)->after('metadata');
            $table->unsignedBigInteger('storage_used_bytes')->default(0)->after('storage_quota_bytes');
        });

        Schema::create('login_attempts', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->boolean('successful')->default(false);
            $table->string('failure_reason')->nullable();
            $table->timestamp('attempted_at')->useCurrent();
            $table->index(['email', 'attempted_at']);
        });

        foreach ($this->indexes as [$table, $columns]) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($columns, $table): void {
                foreach ($columns as $column) {
                    if (! Schema::hasColumn($table, $column)) {
                        continue;
                    }

                    $indexName = "{$table}_{$column}_idx";

                    if ($this->indexExists($table, $indexName)) {
                        continue;
                    }

                    $blueprint->index($column, $indexName);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('login_attempts');

        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropColumn(['storage_quota_bytes', 'storage_used_bytes']);
        });

        foreach ($this->indexes as [$table, $columns]) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($columns, $table): void {
                foreach ($columns as $column) {
                    $indexName = "{$table}_{$column}_idx";

                    if ($this->indexExists($table, $indexName)) {
                        $blueprint->dropIndex($indexName);
                    }
                }
            });
        }
    }

    protected function indexExists(string $table, string $indexName): bool
    {
        $connection = Schema::getConnection();
        $driver = $connection->getDriverName();

        if ($driver === 'pgsql') {
            $result = $connection->select(
                'SELECT 1 FROM pg_indexes WHERE tablename = ? AND indexname = ?',
                [$table, $indexName]
            );

            return count($result) > 0;
        }

        return false;
    }
};
