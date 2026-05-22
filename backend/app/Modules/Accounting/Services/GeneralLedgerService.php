<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class GeneralLedgerService
{
    public function postEntry(JournalEntry $entry): void
    {
        $entry->load('lines.account');

        foreach ($entry->lines as $line) {
            $line->account->applyBalanceDelta(
                (float) $line->debit,
                (float) $line->credit
            );
        }
    }

    public function reverseBalances(JournalEntry $entry): void
    {
        $entry->load('lines.account');

        foreach ($entry->lines as $line) {
            $line->account->applyBalanceDelta(
                (float) $line->credit,
                (float) $line->debit
            );
        }
    }

    public function accountLedger(int $accountId, ?string $from = null, ?string $to = null): array
    {
        $account = ChartOfAccount::findOrFail($accountId);

        $query = JournalEntryLine::query()
            ->with(['journalEntry', 'account'])
            ->where('account_id', $accountId)
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'));

        if ($from) {
            $query->whereHas('journalEntry', fn ($q) => $q->where('entry_date', '>=', $from));
        }
        if ($to) {
            $query->whereHas('journalEntry', fn ($q) => $q->where('entry_date', '<=', $to));
        }

        $lines = $query
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->orderBy('journal_entries.entry_date')
            ->orderBy('journal_entry_lines.line_number')
            ->select('journal_entry_lines.*')
            ->get();

        $running = (float) $account->opening_balance;
        $movements = [];

        foreach ($lines as $line) {
            $debit = (float) $line->debit;
            $credit = (float) $line->credit;
            $running += $account->isDebitNormal()
                ? ($debit - $credit)
                : ($credit - $debit);

            $movements[] = [
                'date' => $line->journalEntry->entry_date->format('Y-m-d'),
                'entry_number' => $line->journalEntry->entry_number,
                'narration' => $line->description ?? $line->journalEntry->narration,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => round($running, 4),
            ];
        }

        return [
            'account' => $account,
            'opening_balance' => (float) $account->opening_balance,
            'current_balance' => (float) $account->current_balance,
            'movements' => $movements,
        ];
    }

    public function trialBalance(int $organizationId, ?string $asOf = null): Collection
    {
        return ChartOfAccount::query()
            ->where('organization_id', $organizationId)
            ->where('is_group', false)
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->map(fn (ChartOfAccount $account) => [
                'account_id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'root_type' => $account->root_type,
                'debit' => $account->isDebitNormal() && $account->current_balance > 0
                    ? (float) $account->current_balance : 0,
                'credit' => ! $account->isDebitNormal() && $account->current_balance > 0
                    ? (float) $account->current_balance : 0,
            ]);
    }

    public function findSystemAccount(int $organizationId, string $accountType): ChartOfAccount
    {
        $account = ChartOfAccount::query()
            ->where('organization_id', $organizationId)
            ->where('account_type', $accountType)
            ->where('is_active', true)
            ->first();

        if (! $account) {
            throw new \RuntimeException("System account type [{$accountType}] is not configured.");
        }

        return $account;
    }
}
