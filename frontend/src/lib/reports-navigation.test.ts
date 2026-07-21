import { describe, expect, it } from "vitest";
import { reportCards } from "@/lib/reports-navigation";

function visibleReportTitles(permissions: string[], isSuperAdmin = false): string[] {
  return reportCards
    .filter((card) => isSuperAdmin || permissions.includes(card.permission))
    .map((card) => card.title);
}

describe("reports hub visibility", () => {
  it("shows only Daily Conveyance for Sales/Engineer with conveyance view", () => {
    const titles = visibleReportTitles(["reporting.daily-conveyance.view"]);
    expect(titles).toEqual(["Daily Conveyance Report"]);
    expect(titles).not.toContain("Financial Reports");
    expect(titles).not.toContain("Sales Analytics");
  });

  it("shows Financial Reports when accounting.reports.view is granted", () => {
    const titles = visibleReportTitles([
      "reporting.daily-conveyance.view",
      "accounting.reports.view",
    ]);
    expect(titles).toContain("Daily Conveyance Report");
    expect(titles).toContain("Financial Reports");
    expect(titles).not.toContain("Sales Analytics");
  });

  it("shows other report modules when reporting.reports.view is granted", () => {
    const titles = visibleReportTitles([
      "reporting.daily-conveyance.view",
      "reporting.reports.view",
    ]);
    expect(titles).toContain("Daily Conveyance Report");
    expect(titles).not.toContain("Financial Reports");
    expect(titles).toContain("Sales Analytics");
  });

  it("shows all cards for Super Admin regardless of permission list", () => {
    const titles = visibleReportTitles([], true);
    expect(titles.length).toBe(reportCards.length);
  });
});
