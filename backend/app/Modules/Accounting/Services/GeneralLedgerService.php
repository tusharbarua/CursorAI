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
        $accounts = ChartOfAccount::query()
            ->where('organization_id', $organizationId)
            ->where('is_group', false)
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        if (! $asOf) {
            return $accounts->map(fn (ChartOfAccount $account) => $this->trialBalanceRow(
                $account,
                (float) $account->current_balance,
                null
            ));
        }

        return $accounts->map(function (ChartOfAccount $account) use ($asOf) {
            $lines = JournalEntryLine::query()
                ->where('account_id', $account->id)
                ->whereHas('journalEntry', function ($q) use ($asOf) {
                    $q->where('status', 'posted')->whereDate('entry_date', '<=', $asOf);
                })
                ->get();

            $debit = (float) $lines->sum('debit');
            $credit = (float) $lines->sum('credit');
            $opening = (float) $account->opening_balance;
            $balance = $account->isDebitNormal()
                ? round($opening + $debit - $credit, 4)
                : round($opening + $credit - $debit, 4);

            return $this->trialBalanceRow($account, $balance, $asOf);
        });
    }

    /**
     * @return array{account_id:int,code:string,name:string,root_type:string,debit:float,credit:float,as_of:?string}
     */
    protected function trialBalanceRow(ChartOfAccount $account, float $signedBalance, ?string $asOf): array
    {
        $debit = 0.0;
        $credit = 0.0;

        if ($account->isDebitNormal()) {
            if ($signedBalance >= 0) {
                $debit = $signedBalance;
            } else {
                $credit = abs($signedBalance);
            }
        } elseif ($signedBalance >= 0) {
            $credit = $signedBalance;
        } else {
            $debit = abs($signedBalance);
        }

        return [
            'account_id' => $account->id,
            'code' => $account->code,
            'name' => $account->name,
            'root_type' => $account->root_type,
            'debit' => $debit,
            'credit' => $credit,
            'as_of' => $asOf,
        ];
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
