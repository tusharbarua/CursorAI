import axios, { type AxiosError, type InternalAxiosRequestConfig } from "axios";
import { getResolvedApiBaseUrl } from "@/lib/api-base-url";
import { isRetryableError } from "@/lib/api-retry";

// Baked at build time via NEXT_PUBLIC_API_URL (must end with /api/v1).
const API_URL = getResolvedApiBaseUrl();

if (typeof window !== "undefined") {
  // Remove credentials persisted by releases prior to session-scoped token storage.
  localStorage.removeItem("alektra_auth_token");
  localStorage.removeItem("alektra-auth");
  document.cookie =
    "alektra_auth_token=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT";
}

export const api = axios.create({
  baseURL: API_URL,
  headers: {
    Accept: "application/json",
    "Content-Type": "application/json",
  },
  withCredentials: false,
});

api.interceptors.request.use((config: InternalAxiosRequestConfig) => {
  if (typeof window !== "undefined") {
    const token = sessionStorage.getItem("alektra_auth_token");
    if (token) {
      config.headers.Authorization = `Bearer ${token}`;
    }
  }
  return config;
});

api.interceptors.response.use(
  (response) => response,
  async (error: AxiosError) => {
    const config = error.config as InternalAxiosRequestConfig & { _retryCount?: number };

    if (
      config &&
      (config.method === "get" || config.method === "GET") &&
      isRetryableError(error) &&
      (config._retryCount ?? 0) < 2
    ) {
      const retryCount = (config._retryCount ?? 0) + 1;
      config._retryCount = retryCount;
      await new Promise((resolve) => setTimeout(resolve, 600 * retryCount));
      return api.request(config);
    }

    if (error.response?.status === 401 && typeof window !== "undefined") {
      const path = window.location.pathname;
      if (!path.startsWith("/login")) {
        sessionStorage.removeItem("alektra_auth_token");
        document.cookie =
          "alektra_authenticated=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT";
        window.location.href = "/login";
      }
    }

    if (error.response?.status === 403 && typeof window !== "undefined") {
      // Permission denials are handled by route/action guards; avoid noisy redirects.
    }

    return Promise.reject(error);
  }
);

export default api;
