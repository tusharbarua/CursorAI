export const ZERO_COST_REASON_OPTIONS = [
  { value: "paid_by_teammate", label: "Paid by teammate" },
  { value: "company_vehicle", label: "Company vehicle" },
  { value: "customer_arranged", label: "Customer-arranged transport" },
  { value: "project_arranged", label: "Project-arranged transport" },
  { value: "shared_ride", label: "Shared ride" },
  { value: "on_foot", label: "Travelled on foot" },
  { value: "other", label: "Other" },
] as const;

export type ZeroCostReasonValue = (typeof ZERO_COST_REASON_OPTIONS)[number]["value"];

export function formatZeroCostRemarks(
  reason: string,
  otherText?: string | null
): string {
  const option = ZERO_COST_REASON_OPTIONS.find((item) => item.value === reason);
  if (!option) {
    return otherText?.trim() || reason.trim();
  }
  if (option.value === "other") {
    const detail = otherText?.trim() || "";
    return detail ? `Zero-cost: Other — ${detail}` : "Zero-cost: Other";
  }
  return `Zero-cost: ${option.label}`;
}

export function parseZeroCostRemarks(remarks?: string | null): {
  reason: ZeroCostReasonValue | "";
  other: string;
} {
  const text = remarks?.trim() ?? "";
  if (!text) {
    return { reason: "", other: "" };
  }

  const otherMatch = /^Zero-cost:\s*Other\s*[—-]\s*(.+)$/i.exec(text);
  if (otherMatch) {
    return { reason: "other", other: otherMatch[1].trim() };
  }
  if (/^Zero-cost:\s*Other$/i.test(text)) {
    return { reason: "other", other: "" };
  }

  for (const option of ZERO_COST_REASON_OPTIONS) {
    if (option.value === "other") continue;
    if (text === `Zero-cost: ${option.label}`) {
      return { reason: option.value, other: "" };
    }
  }

  // Existing free-text remarks still count as a zero-cost explanation.
  return { reason: "other", other: text };
}

export function composeZeroCostRemarks(input: {
  amount: number;
  remarks?: string | null;
  zero_cost_reason?: string | null;
  zero_cost_other?: string | null;
}): string | null {
  if (Number(input.amount) !== 0) {
    const trimmed = input.remarks?.trim();
    return trimmed ? trimmed : null;
  }

  if (input.zero_cost_reason?.trim()) {
    return formatZeroCostRemarks(input.zero_cost_reason, input.zero_cost_other);
  }

  const trimmed = input.remarks?.trim();
  return trimmed ? trimmed : null;
}
