<?php

namespace App\Modules\Accounting\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\BankReconciliation;
use App\Modules\Accounting\Models\BankReconciliationReopenAudit;
use App\Modules\Accounting\Models\BankTransaction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class BankAccountController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $rows = BankAccount::query()
            ->where('organization_id', $request->user()->organization_id)
            ->with(['ledgerAccount:id,code,name', 'legacyAccount:id,code,name'])
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return $this->success($rows);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'branch_name' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:100'],
            'routing_number' => ['nullable', 'string', 'max:100'],
            'account_type' => ['nullable', Rule::in(['current', 'savings', 'petty_cash'])],
            'currency' => ['nullable', 'string', 'max:10'],
            'opening_balance' => ['nullable', 'numeric'],
            'chart_of_account_id' => [
                'nullable',
                'integer',
                Rule::exists('chart_of_accounts', 'id')->where('organization_id', $orgId),
            ],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        $account = DB::transaction(function () use ($orgId, $data) {
            if (! empty($data['is_default'])) {
                BankAccount::query()->where('organization_id', $orgId)->update(['is_default' => false]);
            }

            $coaId = $data['chart_of_account_id'] ?? null;

            return BankAccount::query()->create([
                'organization_id' => $orgId,
                'name' => $data['name'],
                'bank_name' => $data['bank_name'] ?? null,
                'branch_name' => $data['branch_name'] ?? null,
                'account_number' => $data['account_number'] ?? null,
                'routing_number' => $data['routing_number'] ?? null,
                'account_type' => $data['account_type'] ?? 'current',
                'currency' => $data['currency'] ?? 'BDT',
                'opening_balance' => $data['opening_balance'] ?? 0,
                'current_balance' => $data['opening_balance'] ?? 0,
                'chart_of_account_id' => $coaId,
                'account_id' => $coaId,
                'is_active' => $data['is_active'] ?? true,
                'is_default' => $data['is_default'] ?? false,
            ]);
        });

        return $this->success($account->load(['ledgerAccount', 'legacyAccount']), 'Bank account created', 201);
    }

    public function update(Request $request, BankAccount $bankAccount): JsonResponse
    {
        $this->authorizeBankAccount($bankAccount);
        $orgId = $request->user()->organization_id;

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'branch_name' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:100'],
            'routing_number' => ['nullable', 'string', 'max:100'],
            'account_type' => ['nullable', Rule::in(['current', 'savings', 'petty_cash'])],
            'currency' => ['nullable', 'string', 'max:10'],
            'chart_of_account_id' => [
                'nullable',
                'integer',
                Rule::exists('chart_of_accounts', 'id')->where('organization_id', $orgId),
            ],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($bankAccount, $orgId, $data) {
            if (! empty($data['is_default'])) {
                BankAccount::query()
                    ->where('organization_id', $orgId)
                    ->where('id', '!=', $bankAccount->id)
                    ->update(['is_default' => false]);
            }

            if (array_key_exists('chart_of_account_id', $data)) {
                $data['account_id'] = $data['chart_of_account_id'];
            }

            $bankAccount->update($data);
        });

        return $this->success($bankAccount->fresh()->load(['ledgerAccount', 'legacyAccount']), 'Bank account updated');
    }

    public function transactions(Request $request, BankAccount $bankAccount): JsonResponse
    {
        $this->authorizeBankAccount($bankAccount);

        $query = BankTransaction::query()
            ->where('bank_account_id', $bankAccount->id)
            ->orderByDesc('transaction_date')
            ->orderByDesc('id');

        if ($from = $request->query('from')) {
            $query->whereDate('transaction_date', '>=', $from);
        }
        if ($to = $request->query('to')) {
            $query->whereDate('transaction_date', '<=', $to);
        }

        return $this->success($query->limit(200)->get());
    }

    public function transfer(Request $request, AccountingPostingService $posting): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $userId = $request->user()->id;

        $data = $request->validate([
            'from_bank_account_id' => ['required', 'integer', Rule::exists('bank_accounts', 'id')->where('organization_id', $orgId)],
            'to_bank_account_id' => ['required', 'integer', 'different:from_bank_account_id', Rule::exists('bank_accounts', 'id')->where('organization_id', $orgId)],
            'amount' => ['required', 'numeric', 'gt:0'],
            'transfer_date' => ['required', 'date'],
            'reference_no' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $from = BankAccount::query()->findOrFail($data['from_bank_account_id']);
        $to = BankAccount::query()->findOrFail($data['to_bank_account_id']);

        $fromCoaId = $from->resolvedChartOfAccountId();
        $toCoaId = $to->resolvedChartOfAccountId();

        if (! $fromCoaId || ! $toCoaId) {
            throw new InvalidArgumentException('Both bank accounts must be linked to chart of accounts before transfer.');
        }

        if (ChartOfAccount::query()->where('organization_id', $orgId)->whereIn('id', [$fromCoaId, $toCoaId])->count() < 2) {
            throw new InvalidArgumentException('Linked chart of accounts were not found for this organization.');
        }

        $amount = round((float) $data['amount'], 4);
        $date = $data['transfer_date'];
        $idempotency = sprintf('bank-transfer:%d:%d:%d:%s:%.4f', $orgId, $from->id, $to->id, $date, $amount);

        $result = DB::transaction(function () use ($posting, $orgId, $userId, $from, $to, $fromCoaId, $toCoaId, $amount, $date, $data, $idempotency) {
            $journal = $posting->postBalancedJournal(
                $orgId,
                $userId,
                $idempotency,
                $date,
                [
                    [
                        'account_id' => $toCoaId,
                        'debit' => $amount,
                        'credit' => 0,
                        'description' => $data['description'] ?? "Transfer from {$from->name}",
                    ],
                    [
                        'account_id' => $fromCoaId,
                        'debit' => 0,
                        'credit' => $amount,
                        'description' => $data['description'] ?? "Transfer to {$to->name}",
                    ],
                ],
                $data['description'] ?? "Bank transfer {$from->name} → {$to->name}",
                'bank_transfer',
                null,
                $data['reference_no'] ?? null,
                'auto'
            );

            $from->decrement('current_balance', $amount);
            $to->increment('current_balance', $amount);
            $from->refresh();
            $to->refresh();

            $outTxn = BankTransaction::query()->create([
                'organization_id' => $orgId,
                'bank_account_id' => $from->id,
                'transaction_date' => $date,
                'type' => 'transfer',
                'reference_no' => $data['reference_no'] ?? null,
                'description' => $data['description'] ?? "Transfer to {$to->name}",
                'amount' => -$amount,
                'balance_after' => $from->current_balance,
                'status' => 'cleared',
                'source_type' => 'bank_transfer',
                'source_id' => $to->id,
                'journal_entry_id' => $journal->id,
            ]);

            $inTxn = BankTransaction::query()->create([
                'organization_id' => $orgId,
                'bank_account_id' => $to->id,
                'transaction_date' => $date,
                'type' => 'transfer',
                'reference_no' => $data['reference_no'] ?? null,
                'description' => $data['description'] ?? "Transfer from {$from->name}",
                'amount' => $amount,
                'balance_after' => $to->current_balance,
                'status' => 'cleared',
                'source_type' => 'bank_transfer',
                'source_id' => $from->id,
                'journal_entry_id' => $journal->id,
            ]);

            return [
                'journal_entry' => $journal->load('lines'),
                'from_transaction' => $outTxn,
                'to_transaction' => $inTxn,
            ];
        });

        return $this->success($result, 'Transfer posted', 201);
    }

    public function reconcile(Request $request, BankAccount $bankAccount): JsonResponse
    {
        $this->authorizeBankAccount($bankAccount);

        $data = $request->validate([
            'statement_date' => ['required', 'date'],
            'statement_balance' => ['required', 'numeric'],
            'notes' => ['nullable', 'string'],
        ]);

        $bookBalance = (float) $bankAccount->current_balance;
        $statementBalance = round((float) $data['statement_balance'], 4);
        $difference = round($statementBalance - $bookBalance, 4);

        if (abs($difference) > 0.0001) {
            return $this->error(
                'Reconciliation difference must be zero. Adjust books or statement before completing.',
                422,
                [
                    'book_balance' => $bookBalance,
                    'statement_balance' => $statementBalance,
                    'difference' => $difference,
                ]
            );
        }

        $row = BankReconciliation::query()->create([
            'organization_id' => $bankAccount->organization_id,
            'bank_account_id' => $bankAccount->id,
            'statement_date' => $data['statement_date'],
            'statement_balance' => $statementBalance,
            'book_balance' => $bookBalance,
            'difference' => 0,
            'status' => 'completed',
            'reconciled_by' => $request->user()->id,
            'reconciled_at' => now(),
            'notes' => $data['notes'] ?? null,
        ]);

        BankTransaction::query()
            ->where('bank_account_id', $bankAccount->id)
            ->where('status', 'cleared')
            ->whereDate('transaction_date', '<=', $data['statement_date'])
            ->update([
                'status' => 'reconciled',
                'bank_reconciliation_id' => $row->id,
            ]);

        return $this->success($row, 'Bank reconciliation completed');
    }

    public function reconciliations(Request $request, BankAccount $bankAccount): JsonResponse
    {
        $this->authorizeBankAccount($bankAccount);

        $rows = BankReconciliation::query()
            ->where('bank_account_id', $bankAccount->id)
            ->with([
                'reconciledByUser:id,name',
                'reopenedByUser:id,name',
                'reopenAudits' => fn ($q) => $q->orderByDesc('reopened_at')->limit(5),
            ])
            ->orderByDesc('reconciled_at')
            ->limit(50)
            ->get();

        return $this->success($rows);
    }

    public function reopenReconciliation(Request $request, BankAccount $bankAccount, BankReconciliation $bankReconciliation): JsonResponse
    {
        $this->authorizeBankAccount($bankAccount);

        if ((int) $bankReconciliation->bank_account_id !== (int) $bankAccount->id) {
            abort(404);
        }

        if ($bankReconciliation->status !== 'completed') {
            return $this->error('Only completed reconciliations can be reopened.', 422);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $userId = $request->user()->id;
        $snapshot = $bankReconciliation->only([
            'statement_date', 'statement_balance', 'book_balance', 'difference',
            'status', 'reconciled_by', 'reconciled_at', 'notes',
        ]);

        $result = DB::transaction(function () use ($bankReconciliation, $bankAccount, $userId, $data, $snapshot) {
            BankTransaction::query()
                ->where('bank_reconciliation_id', $bankReconciliation->id)
                ->update([
                    'status' => 'cleared',
                    'bank_reconciliation_id' => null,
                ]);

            $bankReconciliation->update([
                'status' => 'reopened',
                'reopened_at' => now(),
                'reopened_by' => $userId,
                'reopen_reason' => $data['reason'],
            ]);

            $audit = BankReconciliationReopenAudit::query()->create([
                'organization_id' => $bankAccount->organization_id,
                'bank_reconciliation_id' => $bankReconciliation->id,
                'bank_account_id' => $bankAccount->id,
                'reopened_by' => $userId,
                'reason' => $data['reason'],
                'reopened_at' => now(),
                'snapshot' => $snapshot,
            ]);

            AuditService::logSensitiveAction(
                event: 'accounting.bank_reconciliation.reopened',
                module: 'accounting',
                model: $bankReconciliation,
                newValues: [
                    'reason' => $data['reason'],
                    'audit_id' => $audit->id,
                ],
            );

            return $bankReconciliation->fresh(['reopenedByUser', 'reconciledByUser']);
        });

        return $this->success($result, 'Bank reconciliation reopened');
    }

    protected function authorizeBankAccount(BankAccount $bankAccount): void
    {
        if ((int) $bankAccount->organization_id !== (int) request()->user()->organization_id) {
            abort(404);
        }
    }
}
