import { beforeEach, describe, expect, it, vi } from "vitest";
import type { User } from "@/types/api";

const clearAuth = vi.fn();
const setAuth = vi.fn();
const storage = new Map<string, string>();

vi.stubGlobal("sessionStorage", {
  getItem: (key: string) => storage.get(key) ?? null,
  setItem: (key: string, value: string) => {
    storage.set(key, value);
  },
  removeItem: (key: string) => {
    storage.delete(key);
  },
  clear: () => storage.clear(),
});

vi.mock("@/stores/auth-store", () => ({
  useAuthStore: {
    getState: () => ({
      setAuth,
      clearAuth,
    }),
  },
}));

describe("auth-session", () => {
  beforeEach(() => {
    vi.resetModules();
    clearAuth.mockClear();
    setAuth.mockClear();
    storage.clear();
  });

  it("beginAuthenticatedSession clears query cache then sets auth", async () => {
    const clear = vi.fn();
    const { registerAppQueryClient, beginAuthenticatedSession, getAppQueryClient } =
      await import("@/lib/auth-session");

    registerAppQueryClient({ clear } as never);
    expect(getAppQueryClient()).not.toBeNull();

    const user = { id: 42, name: "Admin", roles: ["super-admin"] } as User;
    beginAuthenticatedSession("token-admin", user);

    expect(clear).toHaveBeenCalledTimes(1);
    expect(setAuth).toHaveBeenCalledWith("token-admin", user);
  });

  it("endAuthenticatedSession clears auth and query caches", async () => {
    const clear = vi.fn();

    const { registerAppQueryClient, endAuthenticatedSession } = await import(
      "@/lib/auth-session"
    );
    registerAppQueryClient({ clear } as never);
    endAuthenticatedSession();

    expect(clearAuth).toHaveBeenCalledTimes(1);
    expect(clear).toHaveBeenCalledTimes(1);
  });

  it("switching users never reuses the previous query client cache contents", async () => {
    const clear = vi.fn();
    const { registerAppQueryClient, beginAuthenticatedSession, endAuthenticatedSession } =
      await import("@/lib/auth-session");
    registerAppQueryClient({ clear } as never);

    beginAuthenticatedSession("sales-token", {
      id: 1,
      name: "Sales",
      roles: ["sales"],
    } as User);
    endAuthenticatedSession();
    beginAuthenticatedSession("admin-token", {
      id: 2,
      name: "Admin",
      roles: ["super-admin"],
    } as User);

    expect(clear).toHaveBeenCalledTimes(3);
    expect(setAuth).toHaveBeenLastCalledWith(
      "admin-token",
      expect.objectContaining({ id: 2, roles: ["super-admin"] })
    );
  });
});
