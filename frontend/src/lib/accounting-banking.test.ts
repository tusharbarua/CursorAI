import { describe, expect, it } from "vitest";
import {
  calculateReconciliationDifference,
  isReconciliationBalanced,
  validateBankTransfer,
} from "@/lib/accounting-banking";

describe("bank transfer validation", () => {
  it("blocks transfers between the same account", () => {
    expect(
      validateBankTransfer({
        fromBankAccountId: 3,
        toBankAccountId: 3,
        amount: 100,
      })
    ).toBe("Source and destination accounts must be different.");
  });

  it("blocks zero or negative transfer amounts", () => {
    expect(
      validateBankTransfer({
        fromBankAccountId: 1,
        toBankAccountId: 2,
        amount: 0,
      })
    ).toBe("Transfer amount must be greater than zero.");

    expect(
      validateBankTransfer({
        fromBankAccountId: 1,
        toBankAccountId: 2,
        amount: -50,
      })
    ).toBe("Transfer amount must be greater than zero.");
  });

  it("allows valid transfers", () => {
    expect(
      validateBankTransfer({
        fromBankAccountId: 1,
        toBankAccountId: 2,
        amount: 250.5,
      })
    ).toBeNull();
  });
});

describe("reconciliation difference calculation", () => {
  it("calculates statement minus book balance", () => {
    expect(
      calculateReconciliationDifference({
        statementClosingBalance: 10000,
        bookBalance: 9950.25,
      })
    ).toBe(49.75);
  });

  it("treats near-zero differences as balanced", () => {
    expect(isReconciliationBalanced(0)).toBe(true);
    expect(isReconciliationBalanced(0.00005)).toBe(true);
    expect(isReconciliationBalanced(0.01)).toBe(false);
  });
});
