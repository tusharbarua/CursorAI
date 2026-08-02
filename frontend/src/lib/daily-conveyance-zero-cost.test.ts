import { describe, expect, it } from "vitest";
import {
  composeZeroCostRemarks,
  formatZeroCostRemarks,
  parseZeroCostRemarks,
} from "./daily-conveyance-zero-cost";
import { normalizeEntryPayload } from "./daily-conveyance-api";

describe("zero-cost conveyance helpers", () => {
  it("formats preferred reasons and other text", () => {
    expect(formatZeroCostRemarks("company_vehicle")).toBe("Zero-cost: Company vehicle");
    expect(formatZeroCostRemarks("other", "Client pickup")).toBe(
      "Zero-cost: Other — Client pickup"
    );
  });

  it("requires composed remarks at amount 0", () => {
    expect(
      composeZeroCostRemarks({
        amount: 0,
        zero_cost_reason: "on_foot",
      })
    ).toBe("Zero-cost: Travelled on foot");

    expect(
      composeZeroCostRemarks({
        amount: 0,
        remarks: "",
        zero_cost_reason: "",
      })
    ).toBeNull();
  });

  it("normalizes payload with zero amount and reason into remarks", () => {
    const payload = normalizeEntryPayload({
      conveyance_date: "2026-08-01",
      started_from: "A",
      departure_time: "09:00",
      destination: "B",
      arrival_time: "10:00",
      transport_means: "other",
      other_transport_means: "Walk",
      amount: 0,
      zero_cost_reason: "other",
      zero_cost_other: "Courtesy ride",
      remarks: "",
    });

    expect(payload.amount).toBe(0);
    expect(payload.remarks).toBe("Zero-cost: Other — Courtesy ride");
    expect("zero_cost_reason" in payload).toBe(false);
  });

  it("parses stored zero-cost remarks for edit UI", () => {
    expect(parseZeroCostRemarks("Zero-cost: Company vehicle")).toEqual({
      reason: "company_vehicle",
      other: "",
    });
    expect(parseZeroCostRemarks("Zero-cost: Other — Taxi covered by client")).toEqual({
      reason: "other",
      other: "Taxi covered by client",
    });
  });
});
