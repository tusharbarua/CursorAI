import type { NextConfig } from "next";
import {
  assertValidApiBaseUrl,
  normalizeApiBaseUrl,
} from "./src/lib/api-base-url";

const rawApiUrl = process.env.NEXT_PUBLIC_API_URL ?? "/api/v1";
const apiUrl = assertValidApiBaseUrl(rawApiUrl, {
  // next build sets NODE_ENV=production; reject localhost / Docker hosts then.
  rejectInternalHosts: process.env.NODE_ENV === "production",
});

const nextConfig: NextConfig = {
  reactStrictMode: true,
  output: "standalone",
  env: {
    // Bake the normalized base so browser code never sees a trailing slash
    // or accidental /api (without /v1) misconfiguration that slipped past env.
    NEXT_PUBLIC_API_URL: normalizeApiBaseUrl(apiUrl),
  },
};

export default nextConfig;
