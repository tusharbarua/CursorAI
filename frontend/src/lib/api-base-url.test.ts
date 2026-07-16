import { describe, expect, it } from "vitest";
import {
  apiBaseUrlIncludesV1,
  assertValidApiBaseUrl,
  isInternalDockerApiHost,
  isLocalhostApiHost,
  loginEndpointPath,
  normalizeApiBaseUrl,
  resolveLoginUrl,
} from "@/lib/api-base-url";
import { getLoginErrorMessage, parseLoginSuccess } from "@/lib/auth-login";
import type { ApiSuccessResponse, AuthLoginResponse, User } from "@/types/api";

describe("production API base URL", () => {
  it("accepts the production absolute base ending in /api/v1", () => {
    const url = assertValidApiBaseUrl("https://erp.alektraepc.com/api/v1", {
      rejectInternalHosts: true,
    });
    expect(url).toBe("https://erp.alektraepc.com/api/v1");
    expect(apiBaseUrlIncludesV1(url)).toBe(true);
  });

  it("accepts the same-host relative base /api/v1", () => {
    expect(assertValidApiBaseUrl("/api/v1")).toBe("/api/v1");
  });

  it("rejects production URL missing /v1 (the confirmed bug)", () => {
    expect(() =>
      assertValidApiBaseUrl("https://erp.alektraepc.com/api", {
        rejectInternalHosts: true,
      })
    ).toThrow(/must end with \/api\/v1/);
  });

  it("strips trailing slashes", () => {
    expect(normalizeApiBaseUrl("https://erp.alektraepc.com/api/v1/")).toBe(
      "https://erp.alektraepc.com/api/v1"
    );
  });
});

describe("exact login endpoint", () => {
  it("uses relative axios path /auth/login", () => {
    expect(loginEndpointPath()).toBe("/auth/login");
  });

  it("resolves production login to POST .../api/v1/auth/login", () => {
    expect(resolveLoginUrl("https://erp.alektraepc.com/api/v1")).toBe(
      "https://erp.alektraepc.com/api/v1/auth/login"
    );
  });

  it("never resolves the broken /api/auth/login path when base is correct", () => {
    const url = resolveLoginUrl("https://erp.alektraepc.com/api/v1");
    expect(url).not.toContain("/api/auth/login");
    expect(url).toMatch(/\/api\/v1\/auth\/login$/);
  });
});

describe("prevention of duplicate /api/v1", () => {
  it("collapses /api/v1/api/v1 in the base URL", () => {
    expect(normalizeApiBaseUrl("https://erp.alektraepc.com/api/v1/api/v1")).toBe(
      "https://erp.alektraepc.com/api/v1"
    );
  });

  it("does not produce /api/v1/api/v1/auth/login", () => {
    expect(resolveLoginUrl("https://erp.alektraepc.com/api/v1/api/v1")).toBe(
      "https://erp.alektraepc.com/api/v1/auth/login"
    );
  });
});

describe("successful response parsing", () => {
  const user = {
    id: 1,
    name: "System Administrator",
    email: "tushar@alektraepc.com",
    roles: ["super-admin"],
  } as User;

  it("reads token and user from response.data.data", () => {
    const response = {
      data: {
        success: true,
        message: "Login successful",
        data: {
          token: "1|test-token",
          token_type: "Bearer",
          user,
        },
      } satisfies ApiSuccessResponse<AuthLoginResponse>,
    };

    expect(parseLoginSuccess(response)).toEqual({
      token: "1|test-token",
      user,
    });
  });

  it("throws when data.token is missing", () => {
    expect(() =>
      parseLoginSuccess({
        data: {
          success: true,
          message: "ok",
          data: { token: "", token_type: "Bearer", user },
        },
      })
    ).toThrow(/missing data\.token/);
  });
});

describe("login error messages", () => {
  it("maps 401 to invalid credentials", () => {
    expect(
      getLoginErrorMessage({
        response: { status: 401, data: { message: "Invalid credentials" } },
      })
    ).toBe("Invalid credentials");
  });

  it("maps 404 to misconfigured API URL message", () => {
    expect(
      getLoginErrorMessage({
        response: { status: 404, data: {} },
      })
    ).toMatch(/API URL may be misconfigured/);
  });

  it("maps 422 to validation field errors", () => {
    expect(
      getLoginErrorMessage({
        response: {
          status: 422,
          data: { errors: { email: ["The email field is required."] } },
        },
      })
    ).toBe("The email field is required.");
  });

  it("maps network errors clearly", () => {
    expect(
      getLoginErrorMessage({
        code: "ERR_NETWORK",
        message: "Network Error",
      })
    ).toMatch(/Network error/i);
  });
});

describe("browser-unsafe hosts", () => {
  it("detects Docker-only service hostnames", () => {
    expect(isInternalDockerApiHost("http://api:9000/api/v1")).toBe(true);
    expect(isInternalDockerApiHost("http://backend/api/v1")).toBe(true);
  });

  it("detects localhost API hosts", () => {
    expect(isLocalhostApiHost("http://localhost:8000/api/v1")).toBe(true);
  });

  it("rejects Docker hosts in production validation", () => {
    expect(() =>
      assertValidApiBaseUrl("http://api/api/v1", { rejectInternalHosts: true })
    ).toThrow(/Docker-only/);
  });
});
