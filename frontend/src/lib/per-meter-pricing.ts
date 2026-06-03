import type { Product } from "@/types/inventory";
import type { QuotationLine } from "@/types/quotations";
import { cableSpecsForQuotationLine } from "@/lib/cable-product-form";

export const PRICING_METHOD_PER_METER = "per_meter";

export function isPerMeterProduct(product: Product): boolean {
  return product.pricing_method === PRICING_METHOD_PER_METER;
}

export function isPerMeterLine(line: QuotationLine): boolean {
  return line.specifications?.pricing_method === PRICING_METHOD_PER_METER;
}

export function formatPerMeterRate(price: number): string {
  return `${price.toFixed(2)} BDT/m`;
}

export function buildPerMeterLineFromProduct(
  product: Product,
  defaultVatRate: number,
  vatEnabled: boolean
): QuotationLine {
  return {
    product_id: product.id,
    description: product.name,
    specifications: cableSpecsForQuotationLine(product),
    quantity: 1,
    unit: "m",
    unit_price: product.selling_price,
    discount_amount: 0,
    vat_rate: vatEnabled ? product.vat_rate ?? defaultVatRate : 0,
    item_type: "product",
  };
}
