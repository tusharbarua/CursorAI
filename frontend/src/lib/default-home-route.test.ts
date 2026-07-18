import { describe, expect, it } from "vitest";
import { getDefaultHomeRoute, userHasExecutiveDashboard } from "@/lib/default-home-route";
import type { User } from "@/types/api";

describe("role-based home routing after login", () => {
  it("routes Sales to the Sales dashboard", () => {
    const user = { id: 1, name: "Sales", email: "s@a.com", roles: ["sales"], permissions: [] } as User;
    expect(getDefaultHomeRoute(user)).toBe("/sales");
    expect(userHasExecutiveDashboard(user)).toBe(false);
  });

  it("routes Super Admin to the executive dashboard", () => {
    const user = { id: 2, name: "Admin", email: "a@a.com", roles: ["super-admin"], permissions: [] } as User;
    expect(getDefaultHomeRoute(user)).toBe("/");
    expect(userHasExecutiveDashboard(user)).toBe(true);
  });

  it("does not keep Sales home after switching to Super Admin identity", () => {
    const sales = { id: 1, name: "Sales", email: "s@a.com", roles: ["sales"], permissions: [] } as User;
    const admin = { id: 2, name: "Admin", email: "a@a.com", roles: ["super-admin"], permissions: [] } as User;
    expect(getDefaultHomeRoute(sales)).toBe("/sales");
    expect(getDefaultHomeRoute(admin)).toBe("/");
  });

  it("routes Engineer to projects and HR to HR", () => {
    expect(
      getDefaultHomeRoute({ id: 3, name: "Eng", email: "e@a.com", roles: ["engineer"] } as User)
    ).toBe("/projects");
    expect(getDefaultHomeRoute({ id: 4, name: "HR", email: "h@a.com", roles: ["hr"] } as User)).toBe(
      "/hr"
    );
  });
});
