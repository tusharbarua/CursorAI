<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntryLine;
use Illuminate\Support\Collection;

class FinancialReportService
{
    public function __construct(
        protected GeneralLedgerService $ledger
    ) {}

    /**
     * @return array{from:string,to:string,income:array,expense:array,total_income:float,total_expense:float,net_profit:float}
     */
    public function profitAndLoss(int $organizationId, string $from, string $to): array
    {
        $incomeRows = $this->periodTotalsByRootType($organizationId, 'income', $from, $to);
        $expenseRows = $this->periodTotalsByRootType($organizationId, 'expense', $from, $to);

        $totalIncome = round((float) $incomeRows->sum('amount'), 4);
        $totalExpense = round((float) $expenseRows->sum('amount'), 4);

        return [
            'from' => $from,
            'to' => $to,
            'income' => $incomeRows->values()->all(),
            'expense' => $expenseRows->values()->all(),
            'total_income' => $totalIncome,
            'total_expense' => $totalExpense,
            'net_profit' => round($totalIncome - $totalExpense, 4),
        ];
    }

    /**
     * @return array{as_of:string,assets:array,liabilities:array,equity:array,total_assets:float,total_liabilities:float,total_equity:float}
     */
    public function balanceSheet(int $organizationId, string $asOf): array
    {
        $tb = $this->ledger->trialBalance($organizationId, $asOf);

        $assets = $this->balanceSheetSection($tb, 'asset');
        $liabilities = $this->balanceSheetSection($tb, 'liability');
        $equity = $this->balanceSheetSection($tb, 'equity');

        return [
            'as_of' => $asOf,
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'total_assets' => round(array_sum(array_column($assets, 'amount')), 4),
            'total_liabilities' => round(array_sum(array_column($liabilities, 'amount')), 4),
            'total_equity' => round(array_sum(array_column($equity, 'amount')), 4),
        ];
    }

    /**
     * Simplified operating cash flow: net change in cash/bank CoA balances for the period.
     *
     * @return array{from:string,to:string,opening_cash:float,closing_cash:float,net_change:float,accounts:array}
     */
    public function cashFlow(int $organizationId, string $from, string $to): array
    {
        $accounts = ChartOfAccount::query()
            ->where('organization_id', $organizationId)
            ->where('is_group', false)
            ->where('is_active', true)
            ->whereIn('account_type', ['bank', 'cash'])
            ->orderBy('code')
            ->get();

        $rows = [];
        $openingCash = 0.0;
        $closingCash = 0.0;

        $dayBefore = date('Y-m-d', strtotime($from.' -1 day'));

        foreach ($accounts as $account) {
            $opening = $this->signedBalanceAsOf($account, $dayBefore);
            $closing = $this->signedBalanceAsOf($account, $to);
            $change = round($closing - $opening, 4);

            $openingCash = round($openingCash + $opening, 4);
            $closingCash = round($closingCash + $closing, 4);

            $rows[] = [
                'account_id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'account_type' => $account->account_type,
                'opening' => $opening,
                'closing' => $closing,
                'net_change' => $change,
            ];
        }

        return [
            'from' => $from,
            'to' => $to,
            'opening_cash' => $openingCash,
            'closing_cash' => $closingCash,
            'net_change' => round($closingCash - $openingCash, 4),
            'accounts' => $rows,
        ];
    }

    /**
     * @return Collection<int, array{account_id:int,code:string,name:string,amount:float}>
     */
    protected function periodTotalsByRootType(int $organizationId, string $rootType, string $from, string $to): Collection
    {
        $accounts = ChartOfAccount::query()
            ->where('organization_id', $organizationId)
            ->where('root_type', $rootType)
            ->where('is_group', false)
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        return $accounts->map(function (ChartOfAccount $account) use ($from, $to) {
            $lines = JournalEntryLine::query()
                ->where('account_id', $account->id)
                ->whereHas('journalEntry', function ($q) use ($from, $to) {
                    $q->where('status', 'posted')
                        ->whereDate('entry_date', '>=', $from)
                        ->whereDate('entry_date', '<=', $to);
                })
                ->get();

            $debit = (float) $lines->sum('debit');
            $credit = (float) $lines->sum('credit');

            // Income: credit-normal; Expense: debit-normal
            $amount = $account->isDebitNormal()
                ? round($debit - $credit, 4)
                : round($credit - $debit, 4);

            return [
                'account_id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'amount' => $amount,
            ];
        })->filter(fn (array $row) => abs($row['amount']) > 0.0001);
    }

    /**
     * @param  Collection<int, array{account_id:int,code:string,name:string,root_type:string,debit:float,credit:float,as_of:?string}>  $tb
     * @return list<array{account_id:int,code:string,name:string,amount:float}>
     */
    protected function balanceSheetSection(Collection $tb, string $rootType): array
    {
        return $tb
            ->filter(fn (array $row) => ($row['root_type'] ?? '') === $rootType)
            ->map(function (array $row) use ($rootType) {
                $amount = in_array($rootType, ['asset'], true)
                    ? round((float) $row['debit'] - (float) $row['credit'], 4)
                    : round((float) $row['credit'] - (float) $row['debit'], 4);

                return [
                    'account_id' => $row['account_id'],
                    'code' => $row['code'],
                    'name' => $row['name'],
                    'amount' => $amount,
                ];
            })
            ->filter(fn (array $row) => abs($row['amount']) > 0.0001)
            ->values()
            ->all();
    }

    protected function signedBalanceAsOf(ChartOfAccount $account, string $asOf): float
    {
        $lines = JournalEntryLine::query()
            ->where('account_id', $account->id)
            ->whereHas('journalEntry', function ($q) use ($asOf) {
                $q->where('status', 'posted')->whereDate('entry_date', '<=', $asOf);
            })
            ->get();

        $debit = (float) $lines->sum('debit');
        $credit = (float) $lines->sum('credit');
        $opening = (float) $account->opening_balance;

        return $account->isDebitNormal()
            ? round($opening + $debit - $credit, 4)
            : round($opening + $credit - $debit, 4);
    }
}
