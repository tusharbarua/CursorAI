<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_expense_entries', function (Blueprint $table) {
            if (! Schema::hasColumn('project_expense_entries', 'journal_entry_id')) {
                $table->foreignId('journal_entry_id')
                    ->nullable()
                    ->after('rejection_reason')
                    ->constrained('journal_entries')
                    ->nullOnDelete();
            }
        });

        $this->addIndexIfMissing('payment_allocations', 'payment_allocations_org_date_idx', ['organization_id', 'allocation_date']);
        $this->addIndexIfMissing('payment_allocations', 'payment_allocations_source_idx', ['source_type', 'source_id']);
        $this->addIndexIfMissing('payment_allocations', 'payment_allocations_target_idx', ['target_type', 'target_id']);
        $this->addIndexIfMissing('journal_entries', 'journal_entries_source_idx', ['organization_id', 'source_type', 'source_id']);
        $this->addIndexIfMissing('journal_entries', 'journal_entries_posting_date_idx', ['organization_id', 'posting_date']);
    }

    public function down(): void
    {
        Schema::table('project_expense_entries', function (Blueprint $table) {
            if (Schema::hasColumn('project_expense_entries', 'journal_entry_id')) {
                $table->dropConstrainedForeignId('journal_entry_id');
            }
        });

        $this->dropIndexIfExists('payment_allocations', 'payment_allocations_org_date_idx');
        $this->dropIndexIfExists('payment_allocations', 'payment_allocations_source_idx');
        $this->dropIndexIfExists('payment_allocations', 'payment_allocations_target_idx');
        $this->dropIndexIfExists('journal_entries', 'journal_entries_source_idx');
        $this->dropIndexIfExists('journal_entries', 'journal_entries_posting_date_idx');
    }

    /** @param  list<string>  $columns */
    private function addIndexIfMissing(string $table, string $index, array $columns): void
    {
        if (! Schema::hasTable($table) || $this->indexExists($table, $index)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($columns, $index) {
            $blueprint->index($columns, $index);
        });
    }

    private function dropIndexIfExists(string $table, string $index): void
    {
        if (! Schema::hasTable($table) || ! $this->indexExists($table, $index)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($index) {
            $blueprint->dropIndex($index);
        });
    }

    private function indexExists(string $table, string $index): bool
    {
        $result = DB::selectOne(
            'select 1 as present from pg_indexes where schemaname = current_schema() and tablename = ? and indexname = ?',
            [$table, $index]
        );

        return $result !== null;
    }
};
