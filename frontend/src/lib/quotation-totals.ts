import type { QuotationLine } from "@/types/quotations";

export function lineNetAmount(line: QuotationLine): number {
  const qty = Number(line.quantity) || 0;
  const price = Number(line.unit_price) || 0;
  const discount = Number(line.discount_amount) || 0;
  return Math.max(0, qty * price - discount);
}

export function computeQuotationPreviewTotals(
  lines: QuotationLine[],
  options: {
    vatEnabled?: boolean;
    vatInclusive?: boolean;
    defaultVatRate?: number;
    discountAmount?: number;
  } = {}
): { subtotal: number; vatAmount: number; totalAmount: number } {
  const vatEnabled = options.vatEnabled !== false;
  const vatInclusive = options.vatInclusive === true;
  const defaultVatRate = options.defaultVatRate ?? 15;
  const discountAmount = options.discountAmount ?? 0;

  let subtotal = 0;
  let vatAmount = 0;
  let totalAmount = 0;

  for (const line of lines) {
    if (line.is_optional) continue;

    const net = lineNetAmount(line);
    const vatRate = vatEnabled ? (Number(line.vat_rate) || defaultVatRate) / 100 : 0;

    if (!vatEnabled) {
      subtotal += net;
      totalAmount += net;
      continue;
    }

    if (vatInclusive) {
      const netExVat = net / (1 + vatRate);
      const vat = net - netExVat;
      subtotal += netExVat;
      vatAmount += vat;
      totalAmount += net;
    } else {
      const vat = net * vatRate;
      subtotal += net;
      vatAmount += vat;
      totalAmount += net + vat;
    }
  }

  const discount = Math.max(0, discountAmount);
  if (discount > 0 && subtotal > 0) {
    const ratio = Math.min(1, discount / subtotal);
    subtotal = Math.max(0, subtotal - discount);
    vatAmount = Math.max(0, vatAmount * (1 - ratio));
    totalAmount = subtotal + vatAmount;
  }

  return {
    subtotal: Math.round(subtotal * 100) / 100,
    vatAmount: Math.round(vatAmount * 100) / 100,
    totalAmount: Math.round(totalAmount * 100) / 100,
  };
}
