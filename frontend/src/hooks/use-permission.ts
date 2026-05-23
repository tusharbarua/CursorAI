"use client";

import { canAccessRoute, resolveRoutePermission } from "@/lib/permissions";
import { useAuthStore } from "@/stores/auth-store";

export function usePermission(permission: string): boolean {
  const user = useAuthStore((s) => s.user);
  if (!user?.permissions) return false;
  if (user.roles?.includes("super-admin")) return true;
  return user.permissions.includes(permission);
}

export function useAnyPermission(permissions: string[]): boolean {
  const user = useAuthStore((s) => s.user);
  if (!user?.permissions) return false;
  if (user.roles?.includes("super-admin")) return true;
  return permissions.some((p) => user.permissions?.includes(p));
}

export function useFinancialAccess(): boolean {
  const user = useAuthStore((s) => s.user);
  if (user?.roles?.includes("super-admin")) return true;
  return Boolean(user?.has_financial_access);
}

export function useRouteAccess(pathname: string): {
  allowed: boolean;
  requiredPermission: string | null;
  requiresFinancial: boolean;
} {
  const user = useAuthStore((s) => s.user);
  const rule = resolveRoutePermission(pathname);
  const allowed = canAccessRoute(
    pathname,
    user?.permissions,
    user?.roles,
    Boolean(user?.has_financial_access)
  );

  return {
    allowed,
    requiredPermission: rule?.permission ?? null,
    requiresFinancial: Boolean(rule?.requireFinancial),
  };
}
