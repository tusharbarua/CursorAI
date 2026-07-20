import { describe, expect, it } from "vitest";
import {
  calculateReconciliationDifference,
  canReopenReconciliation,
  formatReopenAuditSummary,
  isReconciliationBalanced,
  validateBankTransfer,
  validateReopenConfirmation,
  validateReopenReason,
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

describe("reopen reconciliation validation", () => {
  it("requires a reason of at least three characters", () => {
    expect(validateReopenReason("")).toBe("A reason of at least 3 characters is required.");
    expect(validateReopenReason("  ab ")).toBe("A reason of at least 3 characters is required.");
    expect(validateReopenReason("Matched in error")).toBeNull();
  });

  it("rejects overly long reasons", () => {
    expect(validateReopenReason("x".repeat(2001))).toBe(
      "Reason must be 2000 characters or fewer."
    );
  });

  it("requires explicit confirmation before reopen", () => {
    expect(validateReopenConfirmation(false)).toBe(
      "Confirm that you understand the accounting impact before reopening."
    );
    expect(validateReopenConfirmation(true)).toBeNull();
  });

  it("hides reopen action without permission or for non-completed rows", () => {
    expect(
      canReopenReconciliation({ status: "completed", hasPermission: false })
    ).toBe(false);
    expect(
      canReopenReconciliation({ status: "reopened", hasPermission: true })
    ).toBe(false);
    expect(
      canReopenReconciliation({ status: "completed", hasPermission: true })
    ).toBe(true);
  });

  it("formats audit information after successful reopen", () => {
    expect(
      formatReopenAuditSummary({
        status: "reopened",
        reconciled_at: "2026-06-15T10:00:00Z",
        reopened_at: "2026-06-20T12:00:00Z",
        reopen_reason: "Missing fee entry",
        reopened_by_user: { id: 1, name: "Accounts User" },
      })
    ).toBe(
      "Reopened 2026-06-20 by Accounts User — Missing fee entry (originally completed 2026-06-15)"
    );
  });
});
