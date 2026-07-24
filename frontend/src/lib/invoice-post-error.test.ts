import { describe, expect, it } from "vitest";
import { AxiosError } from "axios";
import { getApiErrorMessage } from "@/lib/api-error";

describe("invoice post 422 message surfacing", () => {
  it("surfaces backend financial year message instead of generic Post failed", () => {
    const err = new AxiosError("Request failed");
    err.response = {
      status: 422,
      statusText: "Unprocessable Entity",
      headers: {},
      config: {} as never,
      data: {
        success: false,
        message:
          "No active financial year covers this entry date (23 July 2026). Configure or activate the applicable financial year under Accounting → Settings → Financial Years & Periods.",
        errors: {},
      },
    };

    const message = getApiErrorMessage(err, "Post failed");
    expect(message).toContain("No active financial year covers this entry date");
    expect(message).not.toBe("Post failed");
  });
});
