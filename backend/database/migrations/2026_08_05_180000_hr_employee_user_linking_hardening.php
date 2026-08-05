<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additive hardening for atomic employee onboarding / user linking.
 * Does not modify or delete existing user/employee/report rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'is_system_account')) {
                $table->boolean('is_system_account')->default(false)->after('has_financial_access');
            }
            if (! Schema::hasColumn('users', 'must_change_password')) {
                $table->boolean('must_change_password')->default(false)->after('is_system_account');
            }
            if (! Schema::hasColumn('users', 'system_account_reason')) {
                $table->string('system_account_reason', 500)->nullable()->after('must_change_password');
            }
            if (! Schema::hasColumn('users', 'password_set_at')) {
                $table->timestamp('password_set_at')->nullable()->after('system_account_reason');
            }
            if (! Schema::hasColumn('users', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('password_set_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('users', 'creation_source')) {
                $table->string('creation_source', 80)->nullable()->after('created_by');
            }
            if (! Schema::hasColumn('users', 'creation_correlation_id')) {
                $table->string('creation_correlation_id', 64)->nullable()->after('creation_source');
            }
        });

        Schema::table('employees', function (Blueprint $table) {
            if (! Schema::hasColumn('employees', 'onboarding_idempotency_key')) {
                $table->string('onboarding_idempotency_key', 64)->nullable()->after('deleted_by');
            }
        });

        if (Schema::hasTable('employees') && ! $this->indexExists('employees', 'employees_org_onboarding_idempotency_unique')) {
            DB::statement(
                'CREATE UNIQUE INDEX employees_org_onboarding_idempotency_unique ON employees (organization_id, onboarding_idempotency_key) WHERE onboarding_idempotency_key IS NOT NULL'
            );
        }

        // One employee per login (null user_id allowed for HR-only records).
        // Preflight: fail clearly if duplicates exist — never silent merge/delete.
        if (Schema::hasTable('employees') && ! $this->indexExists('employees', 'employees_user_id_unique_not_null')) {
            $duplicates = DB::select(
                'SELECT user_id, COUNT(*) AS cnt
                 FROM employees
                 WHERE user_id IS NOT NULL AND deleted_at IS NULL
                 GROUP BY user_id
                 HAVING COUNT(*) > 1
                 ORDER BY cnt DESC
                 LIMIT 20'
            );

            if ($duplicates !== []) {
                $summary = collect($duplicates)
                    ->map(fn ($row) => "user_id={$row->user_id} count={$row->cnt}")
                    ->implode('; ');

                throw new RuntimeException(
                    'Cannot create unique index employees_user_id_unique_not_null: duplicate active employees.user_id values found. '
                    .'Resolve manually (no silent merge/delete). Duplicates: '.$summary
                );
            }

            DB::statement(
                'CREATE UNIQUE INDEX employees_user_id_unique_not_null ON employees (user_id) WHERE user_id IS NOT NULL AND deleted_at IS NULL'
            );
        }
    }

    public function down(): void
    {
        if ($this->indexExists('employees', 'employees_user_id_unique_not_null')) {
            DB::statement('DROP INDEX IF EXISTS employees_user_id_unique_not_null');
        }
        if ($this->indexExists('employees', 'employees_org_onboarding_idempotency_unique')) {
            DB::statement('DROP INDEX IF EXISTS employees_org_onboarding_idempotency_unique');
        }

        Schema::table('employees', function (Blueprint $table) {
            if (Schema::hasColumn('employees', 'onboarding_idempotency_key')) {
                $table->dropColumn('onboarding_idempotency_key');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'created_by')) {
                $table->dropConstrainedForeignId('created_by');
            }
            foreach (['creation_correlation_id', 'creation_source', 'password_set_at', 'system_account_reason', 'must_change_password', 'is_system_account'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    protected function indexExists(string $table, string $index): bool
    {
        $rows = DB::select(
            'SELECT 1 FROM pg_indexes WHERE tablename = ? AND indexname = ? LIMIT 1',
            [$table, $index]
        );

        return $rows !== [];
    }
};
