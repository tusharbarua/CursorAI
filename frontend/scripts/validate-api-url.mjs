/**
 * Build-time guard for NEXT_PUBLIC_API_URL.
 * Rejects values that do not end with /api/v1 and blocks Docker/localhost hosts
 * when NODE_ENV=production (Next.js production builds / Docker image builds).
 */

const raw = process.env.NEXT_PUBLIC_API_URL ?? "/api/v1";
let url = String(raw).trim().replace(/\/+$/, "");
if (!url) url = "/api/v1";

while (url.includes("/api/v1/api/v1")) {
  url = url.replace(/\/api\/v1\/api\/v1/g, "/api/v1");
}

const hasV1 = url === "/api/v1" || url.endsWith("/api/v1");
if (!hasV1) {
  console.error(
    `[validate-api-url] NEXT_PUBLIC_API_URL must end with /api/v1 (got: "${raw}" → "${url}"). ` +
      `Set NEXT_PUBLIC_API_URL=https://erp.alektraepc.com/api/v1 or /api/v1`
  );
  process.exit(1);
}

if (url.includes("/api/v1/api/v1")) {
  console.error(
    `[validate-api-url] NEXT_PUBLIC_API_URL must not duplicate /api/v1 (got: "${url}")`
  );
  process.exit(1);
}

const isProduction = process.env.NODE_ENV === "production";
const internalHost =
  /^(https?:\/\/)?(api|backend|nginx|frontend|postgres|redis|php|worker)(:\d+)?(\/|$)/i;
const localhost =
  /^(https?:\/\/)?(localhost|127\.0\.0\.1|0\.0\.0\.0|\[::1\])(:\d+)?(\/|$)/i;

if (isProduction) {
  if (internalHost.test(url)) {
    console.error(
      `[validate-api-url] Docker-only hostnames are not allowed in production browser builds (got: "${url}")`
    );
    process.exit(1);
  }
  if (localhost.test(url)) {
    console.error(
      `[validate-api-url] localhost API URLs are not allowed in production browser builds (got: "${url}")`
    );
    process.exit(1);
  }
}

console.log(`[validate-api-url] OK → ${url}`);
