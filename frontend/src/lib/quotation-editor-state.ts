import type { QuotationFormPayload, QuotationLine, SolarSummary } from "@/types/quotations";

export function serializeQuotationEditorState(
  form: Partial<QuotationFormPayload>,
  lines: QuotationLine[],
  solar: SolarSummary
): string {
  return JSON.stringify({ form, lines, solar });
}
