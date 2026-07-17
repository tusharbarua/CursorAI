import type { QueryClient } from "@tanstack/react-query";
import { useAuthStore } from "@/stores/auth-store";
import type { User } from "@/types/api";

let appQueryClient: QueryClient | null = null;

export function registerAppQueryClient(client: QueryClient): void {
  appQueryClient = client;
}

export function getAppQueryClient(): QueryClient | null {
  return appQueryClient;
}

/** Wipe all cached API data so a new login cannot inherit the previous user's dashboard. */
export function clearUserScopedQueryCache(): void {
  appQueryClient?.clear();
}

export function readAuthToken(): string | null {
  if (typeof window === "undefined") {
    return null;
  }
  return sessionStorage.getItem("alektra_auth_token");
}

/**
 * Establish a new authenticated session: drop previous caches first, then set auth.
 */
export function beginAuthenticatedSession(token: string, user: User): void {
  clearUserScopedQueryCache();
  useAuthStore.getState().setAuth(token, user);
}

/**
 * Tear down the authenticated session and all user-scoped caches.
 */
export function endAuthenticatedSession(): void {
  useAuthStore.getState().clearAuth();
  clearUserScopedQueryCache();
  if (typeof window !== "undefined") {
    sessionStorage.removeItem("alektra-auth");
  }
}
