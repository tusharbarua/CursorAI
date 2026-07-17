import { describe, expect, it } from "vitest";
import { isBatteryCategory } from "@/lib/battery-product-form";
import { isCableCategory } from "@/lib/cable-product-form";
import { isInverterCategory } from "@/lib/inverter-product-form";
import { isPanelCategory } from "@/lib/solar-panel-product-form";
import type { ProductCategory } from "@/types/inventory";

describe("category-specific field detection", () => {
  it("detects cable by code, slug, or solar_category", () => {
    expect(isCableCategory({ id: 1, code: "CBL", name: "DC/AC Cable" })).toBe(true);
    expect(
      isCableCategory({ id: 2, code: "X", slug: "dc-ac-cable", name: "Cable" })
    ).toBe(true);
    expect(
      isCableCategory({
        id: 3,
        code: "X",
        name: "Cable",
        solar_category: "cable",
      } as ProductCategory)
    ).toBe(true);
    expect(isCableCategory({ id: 4, code: "PNL", name: "Panel" })).toBe(false);
  });

  it("detects panel, inverter, and battery masters", () => {
    expect(
      isPanelCategory({ id: 1, code: "PNL", slug: "solar-module", name: "Solar Module" })
    ).toBe(true);
    expect(
      isInverterCategory({ id: 2, code: "INV", slug: "inverter", name: "Inverter" })
    ).toBe(true);
    expect(
      isBatteryCategory({
        id: 3,
        code: "BAT",
        slug: "battery-ess",
        name: "Battery / Energy Storage System",
      })
    ).toBe(true);
  });

  it("does not show cable fields for panel categories", () => {
    const panel = {
      id: 1,
      code: "PNL",
      slug: "solar-module",
      name: "Solar Module",
      solar_category: "panel" as const,
    };
    expect(isCableCategory(panel)).toBe(false);
    expect(isPanelCategory(panel)).toBe(true);
  });
});
