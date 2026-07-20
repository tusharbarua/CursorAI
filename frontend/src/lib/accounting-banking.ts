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

function roundMoney(value: number): number {
  return Math.round(value * 100) / 100;
}
