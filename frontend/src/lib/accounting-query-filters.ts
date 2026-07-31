export type AgeingTab = "ar" | "ap";
export type AgeingFocus = "all" | "current" | "overdue";

export function getAgeingTab(tab: string | null): AgeingTab {
  return tab === "payable" || tab === "ap" ? "ap" : "ar";
}

export function getAgeingFocus(focus: string | null): AgeingFocus {
  if (focus === "overdue" || focus === "current") return focus;
  return "all";
}

export function getVendorBillStatus(status: string | null): string {
  return status && status !== "all" ? status : "all";
}
