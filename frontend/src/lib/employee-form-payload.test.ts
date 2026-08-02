import { describe, expect, it } from "vitest";
import { appendBooleanFormValue, appendEmployeeFormFields } from "./employee-form-payload";

describe("employee form payload booleans", () => {
  it("appends checked and unchecked as 1/0", () => {
    const fd = new FormData();
    appendBooleanFormValue(fd, "is_active", true);
    appendBooleanFormValue(fd, "onboard", false);
    expect(fd.get("is_active")).toBe("1");
    expect(fd.get("onboard")).toBe("0");
  });

  it("never serializes booleans as true/false strings", () => {
    const fd = new FormData();
    appendEmployeeFormFields(fd, {
      first_name: "Ada",
      is_active: true,
      onboard: false,
      photo: new File([""], "x.jpg"),
    });
    expect(fd.get("is_active")).toBe("1");
    expect(fd.get("onboard")).toBe("0");
    expect(fd.get("first_name")).toBe("Ada");
    expect(fd.get("photo")).toBeNull();
  });
});
