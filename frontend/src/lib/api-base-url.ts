/**
 * Canonical Laravel API base URL helpers.
 *
 * Production must resolve login to:
 *   POST {base}/auth/login  →  https://erp.alektraepc.com/api/v1/auth/login
 *
 * The axios client appends paths like `/auth/login`, so the base must already
 * include `/api/v1` and must not be duplicated.
 */

const DEFAULT_API_BASE_URL = "/api/v1";

/** Hostnames that must never be baked into browser bundles. */
const INTERNAL_HOST_PATTERN =
  /^(https?:\/\/)?(api|backend|nginx|frontend|postgres|redis|php|worker)(:\d+)?(\/|$)/i;

const LOCALHOST_PATTERN =
  /^(https?:\/\/)?(localhost|127\.0\.0\.1|0\.0\.0\.0|\[::1\])(:\d+)?(\/|$)/i;

export function normalizeApiBaseUrl(raw?: string | null): string {
  let url = (raw ?? DEFAULT_API_BASE_URL).trim();
  if (!url) {
    url = DEFAULT_API_BASE_URL;
  }

  // Strip trailing slashes so `${base}/auth/login` never becomes `//auth/login`.
  url = url.replace(/\/+$/, "");

  // Collapse accidental double prefixes: /api/v1/api/v1 → /api/v1
  while (/\/api\/v1\/api\/v1(\/|$)/.test(url) || url.endsWith("/api/v1/api/v1")) {
    url = url.replace(/\/api\/v1\/api\/v1/g, "/api/v1");
  }

  return url;
}

export function apiBaseUrlIncludesV1(url: string): boolean {
  const normalized = normalizeApiBaseUrl(url);
  return normalized === "/api/v1" || normalized.endsWith("/api/v1");
}

export function isInternalDockerApiHost(url: string): boolean {
  return INTERNAL_HOST_PATTERN.test(normalizeApiBaseUrl(url));
}

export function isLocalhostApiHost(url: string): boolean {
  return LOCALHOST_PATTERN.test(normalizeApiBaseUrl(url));
}

export type AssertApiBaseUrlOptions = {
  /** When true, reject localhost and Docker-only service hostnames. */
  rejectInternalHosts?: boolean;
};

/**
 * Throws when NEXT_PUBLIC_API_URL is unsafe for the browser or missing /api/v1.
 */
export function assertValidApiBaseUrl(
  raw: string | undefined | null,
  options: AssertApiBaseUrlOptions = {}
): string {
  const normalized = normalizeApiBaseUrl(raw);

  if (!apiBaseUrlIncludesV1(normalized)) {
    throw new Error(
      `NEXT_PUBLIC_API_URL must end with /api/v1 (got: "${raw ?? ""}" → "${normalized}"). ` +
        `Example: https://erp.alektraepc.com/api/v1 or /api/v1`
    );
  }

  if (normalized.includes("/api/v1/api/v1")) {
    throw new Error(
      `NEXT_PUBLIC_API_URL must not contain a duplicated /api/v1 path (got: "${normalized}")`
    );
  }

  if (options.rejectInternalHosts) {
    if (isInternalDockerApiHost(normalized)) {
      throw new Error(
        `NEXT_PUBLIC_API_URL must not use Docker-only service hostnames in browser builds (got: "${normalized}")`
      );
    }
    if (isLocalhostApiHost(normalized)) {
      throw new Error(
        `NEXT_PUBLIC_API_URL must not use localhost in production browser builds (got: "${normalized}")`
      );
    }
  }

  return normalized;
}

/** Relative axios path appended to the API base URL. */
export function loginEndpointPath(): string {
  return "/auth/login";
}

/**
 * Full login URL after joining base + path.
 * Never produces /api/v1/api/v1/auth/login or /api/auth/login.
 */
export function resolveLoginUrl(rawBase?: string | null): string {
  const base = normalizeApiBaseUrl(rawBase);
  return `${base}${loginEndpointPath()}`;
}

export function getResolvedApiBaseUrl(): string {
  return normalizeApiBaseUrl(process.env.NEXT_PUBLIC_API_URL);
}
