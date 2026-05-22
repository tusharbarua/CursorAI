<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class FinancialBalanceTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_posted_journal_entry_debits_equal_credits(): void
    {
        $org = $this->seedPermissions();
        $user = $this->actingAsAdmin($org);

        $debitAccount = ChartOfAccount::create([
            'organization_id' => $org->id,
            'code' => '9001',
            'name' => 'Test Debit',
            'root_type' => 'asset',
            'account_type' => 'other',
            'is_group' => false,
            'is_active' => true,
            'currency' => 'BDT',
        ]);

        $creditAccount = ChartOfAccount::create([
            'organization_id' => $org->id,
            'code' => '9002',
            'name' => 'Test Credit',
            'root_type' => 'liability',
            'account_type' => 'other',
            'is_group' => false,
            'is_active' => true,
            'currency' => 'BDT',
        ]);

        $entry = JournalEntry::create([
            'organization_id' => $org->id,
            'entry_number' => 'JE-TEST-001',
            'entry_date' => now()->toDateString(),
            'description' => 'Balance test',
            'status' => 'posted',
            'posted_by' => $user->id,
            'posted_at' => now(),
        ]);

        JournalEntryLine::create([
            'organization_id' => $org->id,
            'journal_entry_id' => $entry->id,
            'account_id' => $debitAccount->id,
            'debit' => 1000,
            'credit' => 0,
            'description' => 'Debit line',
        ]);

        JournalEntryLine::create([
            'organization_id' => $org->id,
            'journal_entry_id' => $entry->id,
            'account_id' => $creditAccount->id,
            'debit' => 0,
            'credit' => 1000,
            'description' => 'Credit line',
        ]);

        $totals = JournalEntryLine::query()
            ->where('journal_entry_id', $entry->id)
            ->selectRaw('SUM(debit) as total_debit, SUM(credit) as total_credit')
            ->first();

        $this->assertSame('1000.0000', number_format((float) $totals->total_debit, 4, '.', ''));
        $this->assertSame('1000.0000', number_format((float) $totals->total_credit, 4, '.', ''));
        $this->assertEquals($totals->total_debit, $totals->total_credit);
    }
}
