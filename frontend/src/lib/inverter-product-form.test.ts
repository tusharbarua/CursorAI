import { describe, expect, it } from "vitest";
import {
  buildInverterProductFormFields,
  filterInverterFieldsByType,
  formatInverterSpecValue,
  inverterFormValuesToProductPayload,
} from "@/lib/inverter-product-form";

describe("inverter hybrid voltage behaviour", () => {
  it("shows hybrid voltage selector only for Hybrid inverter", () => {
    const base = buildInverterProductFormFields();
    const ongridFields = filterInverterFieldsByType(base, "Ongrid");
    const hybridFields = filterInverterFieldsByType(base, "Hybrid");

    expect(ongridFields.some((field) => field.name === "hybrid_voltage_level")).toBe(false);
    expect(hybridFields.some((field) => field.name === "hybrid_voltage_level")).toBe(true);
  });

  it("persists stable hybrid voltage code in payload", () => {
    const payload = inverterFormValuesToProductPayload({
      name: "Hybrid Inverter A",
      inverter_type: "Hybrid",
      hybrid_voltage_level: "hybrid-high-voltage",
    });

    expect(payload.hybrid_voltage_level).toBe("hybrid-high-voltage");
    expect((payload.specifications as Record<string, unknown>).hybrid_voltage_level).toBe("hybrid-high-voltage");
  });

  it("formats hybrid voltage labels for display", () => {
    expect(formatInverterSpecValue("hybrid_voltage_level", "hybrid-low-voltage")).toBe("Low Voltage");
    expect(formatInverterSpecValue("hybrid_voltage_level", "hybrid-high-voltage")).toBe("High Voltage");
  });
});
