import { describe, expect, it } from "vitest";
import { resolveDashboardCardHref } from "@/lib/accounting-dashboard-links";
import {
  getAgeingFocus,
  getAgeingTab,
  getVendorBillStatus,
} from "@/lib/accounting-query-filters";

describe("accounting dashboard destinations", () => {
  it.each([
    ["Total AR", "/accounting/customers?filter=open_active"],
    ["Current AR", "/accounting/ageing?tab=ar&focus=current"],
    ["Overdue AR", "/accounting/ageing?tab=ar&focus=overdue"],
    ["Customer advances", "/accounting/advances"],
    ["Draft invoices", "/sales/invoices?status=draft"],
    ["Pending billing", "/accounting/customers?filter=pending_billing"],
    ["Draft vendor bills", "/procurement/vendor-bills?status=draft"],
    ["Unapplied receipts", "/accounting/advances"],
    ["Missing FY", "/accounting/settings/financial-years"],
    ["Missing account mappings", "/accounting/settings"],
  ])("routes %s to its actionable filtered page", (label, href) => {
    expect(resolveDashboardCardHref({ key: label.toLowerCase().replaceAll(" ", "_"), label })).toBe(
      href
    );
  });
});

describe("dashboard query parameter application", () => {
  it("maps receivable/ar and payable/ap tabs to the ageing tabs", () => {
    expect(getAgeingTab("receivable")).toBe("ar");
    expect(getAgeingTab("ar")).toBe("ar");
    expect(getAgeingTab("payable")).toBe("ap");
    expect(getAgeingTab("ap")).toBe("ap");
  });

  it("recognizes ageing focus and vendor-bill status query values", () => {
    expect(getAgeingFocus("overdue")).toBe("overdue");
    expect(getAgeingFocus("current")).toBe("current");
    expect(getAgeingFocus("unexpected")).toBe("all");
    expect(getVendorBillStatus("draft")).toBe("draft");
    expect(getVendorBillStatus(null)).toBe("all");
  });
});
