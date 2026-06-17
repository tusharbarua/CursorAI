import type { Product } from "@/types/inventory";
import type { QuotationCostingLine } from "@/types/quotation-costing";
import type { QuotationLine } from "@/types/quotations";

function unitCostForLine(line: QuotationLine, productsById: Map<number, Product>): number {
  const embedded = (line as QuotationLine & { product?: Product }).product?.standard_cost;
  if (embedded != null) {
    return Number(embedded) || 0;
  }

  if (line.product_id) {
    return Number(productsById.get(line.product_id)?.standard_cost ?? 0) || 0;
  }

  return 0;
}

export function buildCostingPreviewFromLines(
  lines: QuotationLine[],
  quotationValue: number,
  products: Product[] = []
): {
  lines: QuotationCostingLine[];
  totalCost: number;
  profit: number;
  profitMarginPercent: number;
} {
  const productsById = new Map(products.map((p) => [p.id, p]));
  const previewLines: QuotationCostingLine[] = [];
  let sortOrder = 1;

  for (const line of lines) {
    if (line.is_optional) continue;

    const quantity = Number(line.quantity) || 0;
    const unitCost = unitCostForLine(line, productsById);
    const totalCost = Math.round(quantity * unitCost * 100) / 100;

    previewLines.push({
      quotation_line_id: line.id ?? null,
      sort_order: sortOrder++,
      item_name: (line.description || "").trim() || "Item",
      quantity,
      unit: line.unit || "pcs",
      unit_cost: unitCost,
      total_cost: totalCost,
      source: "quotation_line",
    });
  }

  const totalCost = Math.round(previewLines.reduce((sum, line) => sum + line.total_cost, 0) * 100) / 100;
  const profit = Math.round((quotationValue - totalCost) * 100) / 100;
  const profitMarginPercent =
    quotationValue > 0 ? Math.round((profit / quotationValue) * 10000) / 100 : 0;

  return {
    lines: previewLines,
    totalCost,
    profit,
    profitMarginPercent,
  };
}
