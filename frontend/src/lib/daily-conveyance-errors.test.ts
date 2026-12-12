import { describe, expect, it } from "vitest";
import { conveyanceLoadErrorMessage } from "@/lib/daily-conveyance-errors";

describe("conveyanceLoadErrorMessage", () => {
  it("explains a missing connection", () => {
    expect(conveyanceLoadErrorMessage(new Error("Network Error"))).toMatch(/connection/i);
  });

  it("explains an expired session", () => {
    expect(conveyanceLoadErrorMessage({ response: { status: 401 } })).toMatch(/session/i);
  });

  it("explains a permission denial", () => {
    expect(conveyanceLoadErrorMessage({ response: { status: 403, data: {} } })).toMatch(/employee record/i);
  });

  it("explains a server failure", () => {
    expect(conveyanceLoadErrorMessage({ response: { status: 500 } })).toMatch(/server error/i);
  });
});
