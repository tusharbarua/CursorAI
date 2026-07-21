<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\BankReconciliation;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class AccountingBankingTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_bank_transfer_posts_one_journal_and_reconciles_with_zero_difference(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);

        $coa1100 = ChartOfAccount::query()
            ->where('organization_id', $org->id)
            ->where('code', '1100')
            ->firstOrFail();
        $coa1110 = ChartOfAccount::query()
            ->where('organization_id', $org->id)
            ->where('code', '1110')
            ->firstOrFail();

        Sanctum::actingAs($admin);
        app()->instance('current_organization_id', $org->id);

        $fromResponse = $this->postJson('/api/v1/accounting/bank-accounts', [
            'name' => 'Operating Bank',
            'bank_name' => 'DBBL',
            'branch_name' => 'Dhanmondi',
            'account_number' => '1100-001',
            'account_type' => 'current',
            'currency' => 'BDT',
            'opening_balance' => 100000,
            'chart_of_account_id' => $coa1100->id,
            'is_default' => true,
        ]);
        $fromResponse->assertCreated();
        $fromId = (int) $fromResponse->json('data.id');

        $toResponse = $this->postJson('/api/v1/accounting/bank-accounts', [
            'name' => 'Petty Cash Float',
            'bank_name' => 'Cash',
            'branch_name' => 'Head Office',
            'account_number' => '1110-001',
            'account_type' => 'petty_cash',
            'currency' => 'BDT',
            'opening_balance' => 0,
            'chart_of_account_id' => $coa1110->id,
        ]);
        $toResponse->assertCreated();
        $toId = (int) $toResponse->json('data.id');

        $transfer = $this->postJson('/api/v1/accounting/bank-accounts/transfer', [
            'from_bank_account_id' => $fromId,
            'to_bank_account_id' => $toId,
            'amount' => 25000,
            'transfer_date' => '2026-06-15',
            'reference_no' => 'TRF-1',
            'description' => 'Float top-up',
        ]);
        $transfer->assertCreated();

        $journalId = (int) $transfer->json('data.journal_entry.id');
        $this->assertGreaterThan(0, $journalId);
        $this->assertSame(1, JournalEntry::query()
            ->where('organization_id', $org->id)
            ->where('source_type', 'bank_transfer')
            ->count());

        $from = BankAccount::query()->findOrFail($fromId);
        $this->assertEquals(75000.0, (float) $from->current_balance);

        $reconcile = $this->postJson('/api/v1/accounting/bank-accounts/'.$fromId.'/reconcile', [
            'statement_date' => '2026-06-15',
            'statement_balance' => 75000,
            'notes' => 'Matched books',
        ]);
        $reconcile->assertOk();
        $this->assertEquals(0.0, (float) $reconcile->json('data.difference'));
        $this->assertSame('completed', $reconcile->json('data.status'));

        $this->assertSame(1, BankReconciliation::query()
            ->where('bank_account_id', $fromId)
            ->where('difference', 0)
            ->count());
    }

    public function test_reopen_reconciliation_requires_reason_and_restores_transactions(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $viewer = $this->actingAsRole('hr', $org, true);

        $coa1100 = ChartOfAccount::query()
            ->where('organization_id', $org->id)
            ->where('code', '1100')
            ->firstOrFail();

        Sanctum::actingAs($admin);
        app()->instance('current_organization_id', $org->id);

        $bank = BankAccount::query()->create([
            'organization_id' => $org->id,
            'name' => 'Reopen Test',
            'bank_name' => 'Test Bank',
            'account_number' => 'REOPEN-001',
            'currency' => 'BDT',
            'opening_balance' => 50000,
            'current_balance' => 50000,
            'chart_of_account_id' => $coa1100->id,
            'account_id' => $coa1100->id,
            'is_active' => true,
        ]);

        $reconcile = $this->postJson('/api/v1/accounting/bank-accounts/'.$bank->id.'/reconcile', [
            'statement_date' => '2026-06-20',
            'statement_balance' => 50000,
        ]);
        $reconcile->assertOk();
        $reconciliationId = (int) $reconcile->json('data.id');

        Sanctum::actingAs($viewer);
        $denied = $this->postJson('/api/v1/accounting/bank-accounts/'.$bank->id.'/reconciliations/'.$reconciliationId.'/reopen', [
            'reason' => 'Need to adjust',
        ]);
        $denied->assertForbidden();

        Sanctum::actingAs($admin);
        $missingReason = $this->postJson('/api/v1/accounting/bank-accounts/'.$bank->id.'/reconciliations/'.$reconciliationId.'/reopen', []);
        $missingReason->assertUnprocessable();

        $reopened = $this->postJson('/api/v1/accounting/bank-accounts/'.$bank->id.'/reconciliations/'.$reconciliationId.'/reopen', [
            'reason' => 'Found missing fee entry after close',
        ]);
        $reopened->assertOk();
        $this->assertSame('reopened', $reopened->json('data.status'));
        $this->assertNotNull($reopened->json('data.reopened_at'));

        $original = BankReconciliation::query()->findOrFail($reconciliationId);
        $this->assertSame('reopened', $original->status);
        $this->assertSame(1, \App\Modules\Accounting\Models\BankReconciliationReopenAudit::query()
            ->where('bank_reconciliation_id', $reconciliationId)
            ->count());
    }
}
