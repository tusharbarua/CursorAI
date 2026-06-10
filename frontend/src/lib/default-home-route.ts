import type { User } from "@/types/api";
import { canAccessRoute } from "@/lib/permissions";
import { mainNavItems } from "@/lib/navigation";

/** Roles that see the executive overview at `/`. */
export const EXECUTIVE_DASHBOARD_ROLES = ["super-admin", "director", "accounts"] as const;

export function normalizeRoles(roles: unknown): string[] {
  if (!roles) return [];
  if (Array.isArray(roles)) return roles.map(String);
  if (typeof roles === "object") {
    return Object.values(roles as Record<string, unknown>).map(String);
  }
  return [];
}

export function userHasExecutiveDashboard(user?: User | null): boolean {
  const roles = normalizeRoles(user?.roles);
  return roles.some((role) =>
    EXECUTIVE_DASHBOARD_ROLES.includes(role as (typeof EXECUTIVE_DASHBOARD_ROLES)[number])
  );
}

const roleHomeRoutes: Record<string, string> = {
  sales: "/sales",
  procurement: "/procurement",
  "store-manager": "/inventory",
  engineer: "/projects",
  hr: "/hr",
};

/** Default landing route after login — never send operational roles to `/`. */
export function getDefaultHomeRoute(user?: User | null): string {
  if (!user) return "/login";

  if (userHasExecutiveDashboard(user)) {
    return "/";
  }

  const roles = normalizeRoles(user.roles);
  for (const role of roles) {
    const home = roleHomeRoutes[role];
    if (home) return home;
  }

  for (const item of mainNavItems) {
    if (
      item.href !== "/" &&
      canAccessRoute(
        item.href,
        user.permissions,
        roles,
        Boolean(user.has_financial_access)
      )
    ) {
      return item.href;
    }
  }

  return "/sales";
}

export function canAccessExecutiveDashboard(
  permissions: string[] | undefined,
  roles: string[] | undefined
): boolean {
  return userHasExecutiveDashboard({ roles: normalizeRoles(roles), permissions } as User);
}
