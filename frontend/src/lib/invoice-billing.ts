import type { BillableQuotationOption, VatPricingMode } from "@/types/invoices";

/** Default VAT mode from an approved quotation commercial snapshot. */
export function defaultVatModeFromQuotation(
  q: Pick<BillableQuotationOption, "vat_enabled" | "vat_inclusive" | "vat_rate">,
): VatPricingMode {
  if (!q.vat_enabled || q.vat_rate <= 0) return "zero";
  return q.vat_inclusive ? "inclusive" : "exclusive";
}

/**
 * Convert a commercial grand-total target into the unit price for a qty=1 line.
 * Exclusive VAT: price is net so VAT-on-top reaches the grand total.
 * Inclusive / zero: price equals the grand total.
 */
export function unitPriceFromGrandTotal(
  grandTotal: number,
  mode: VatPricingMode,
  vatRate: number,
): number {
  if (mode === "exclusive" && vatRate > 0) {
    return Math.round((grandTotal / (1 + vatRate / 100)) * 10000) / 10000;
  }
  return Math.round(grandTotal * 10000) / 10000;
}

/** Estimate invoice grand total for qty=1 line previews on the create form. */
export function estimateLineGrandTotal(
  unitPrice: number,
  mode: VatPricingMode,
  vatRate: number,
  discountAmount = 0,
): number {
  const base = Math.max(0, unitPrice - discountAmount);
  if (mode === "inclusive" || mode === "zero") return base;
  return base + base * (vatRate / 100);
}
