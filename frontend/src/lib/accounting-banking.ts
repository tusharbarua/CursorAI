export interface BankTransferInput {
  fromBankAccountId: number | string;
  toBankAccountId: number | string;
  amount: number | string;
}

export interface ReconciliationBalances {
  statementClosingBalance: number;
  bookBalance: number;
}

export function validateBankTransfer(input: BankTransferInput): string | null {
  const fromId = Number(input.fromBankAccountId);
  const toId = Number(input.toBankAccountId);
  const amount = Number(input.amount);

  if (!fromId || !toId) {
    return "Select source and destination accounts.";
  }

  if (fromId === toId) {
    return "Source and destination accounts must be different.";
  }

  if (!Number.isFinite(amount) || amount <= 0) {
    return "Transfer amount must be greater than zero.";
  }

  return null;
}

export function calculateReconciliationDifference(
  balances: ReconciliationBalances
): number {
  return roundMoney(balances.statementClosingBalance - balances.bookBalance);
}

export function isReconciliationBalanced(difference: number): boolean {
  return Math.abs(difference) < 0.0001;
}

export function validateReopenReason(reason: string): string | null {
  const trimmed = reason.trim();
  if (trimmed.length < 3) {
    return "A reason of at least 3 characters is required.";
  }
  if (trimmed.length > 2000) {
    return "Reason must be 2000 characters or fewer.";
  }
  return null;
}

export function validateReopenConfirmation(confirmed: boolean): string | null {
  if (!confirmed) {
    return "Confirm that you understand the accounting impact before reopening.";
  }
  return null;
}

export function canReopenReconciliation(input: {
  status: string;
  hasPermission: boolean;
}): boolean {
  return input.hasPermission && input.status === "completed";
}

export function formatReopenAuditSummary(row: {
  status: string;
  reconciled_at?: string | null;
  reopened_at?: string | null;
  reopen_reason?: string | null;
  reopened_by_user?: { id: number; name: string } | null;
}): string | null {
  if (row.status !== "reopened" || !row.reopened_at) {
    return null;
  }
  const reopenedDate = row.reopened_at.slice(0, 10);
  const completedDate = row.reconciled_at?.slice(0, 10) ?? "—";
  const by = row.reopened_by_user?.name ?? "unknown user";
  const reason = row.reopen_reason?.trim() || "No reason recorded";
  return `Reopened ${reopenedDate} by ${by} — ${reason} (originally completed ${completedDate})`;
}

export interface BankReconciliationRow {
  id: number;
  statement_date: string;
  statement_balance: number;
  book_balance: number;
  difference: number;
  status: string;
  reconciled_at?: string | null;
  reopened_at?: string | null;
  reopen_reason?: string | null;
  reconciled_by_user?: { id: number; name: string } | null;
  reopened_by_user?: { id: number; name: string } | null;
  reopen_audits?: Array<{
    id: number;
    reason: string;
    reopened_at: string;
    reopened_by?: { id: number; name: string } | null;
    snapshot?: { reconciled_at?: string | null };
  }>;
}

function roundMoney(value: number): number {
  return Math.round(value * 100) / 100;
}
