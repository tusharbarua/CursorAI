import { describe, expect, it } from "vitest";
import {
  defaultVatModeFromQuotation,
  estimateLineGrandTotal,
  unitPriceFromGrandTotal,
} from "@/lib/invoice-billing";

describe("invoice quotation billing helpers", () => {
  it("defaults vat mode from approved quotation", () => {
    expect(defaultVatModeFromQuotation({ vat_enabled: false, vat_inclusive: false, vat_rate: 0 })).toBe("zero");
    expect(defaultVatModeFromQuotation({ vat_enabled: true, vat_inclusive: true, vat_rate: 15 })).toBe("inclusive");
    expect(defaultVatModeFromQuotation({ vat_enabled: true, vat_inclusive: false, vat_rate: 15 })).toBe("exclusive");
  });

  it("derives exclusive net unit price from remaining grand total", () => {
    expect(unitPriceFromGrandTotal(115000, "exclusive", 15)).toBe(100000);
    expect(unitPriceFromGrandTotal(115000, "inclusive", 15)).toBe(115000);
    expect(unitPriceFromGrandTotal(100000, "zero", 0)).toBe(100000);
  });

  it("estimates exclusive grand total for lump-sum line", () => {
    expect(estimateLineGrandTotal(100000, "exclusive", 15)).toBe(115000);
    expect(estimateLineGrandTotal(115000, "inclusive", 15)).toBe(115000);
  });
});
