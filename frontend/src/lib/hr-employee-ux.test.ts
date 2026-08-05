import { describe, expect, it } from "vitest";
import { readFileSync } from "node:fs";
import { join } from "node:path";

describe("HR employee UX copy", () => {
  it("employee create wizard has reporting-manager empty state and failure reference copy", () => {
    const page = readFileSync(
      join(__dirname, "../app/(dashboard)/hr/employees/new/page.tsx"),
      "utf8"
    );
    expect(page).toContain("No reporting manager");
    expect(page).toContain("No active employees available as managers");
    expect(page).toContain(
      "Employee creation failed. No new User or Employee record was created. Reference:"
    );
    expect(page).not.toContain("/core/users");
  });

  it("HR settings designation form uses department name options and empty-state guidance", () => {
    const page = readFileSync(
      join(__dirname, "../app/(dashboard)/hr/settings/page.tsx"),
      "utf8"
    );
    expect(page).toContain("No departments — add a department first");
    expect(page).toContain("Department is selected by name — not raw IDs.");
    expect(page).toContain('(r.department as Designation["department"])?.name');
  });
});
