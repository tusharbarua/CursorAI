"use client";

import { useAuthStore } from "@/stores/auth-store";
import { useFinancialAccess, usePermission } from "@/hooks/use-permission";
import { ACTION_PERMISSIONS, type ActionPermissionSpec } from "@/lib/action-permissions";
import { userCanManageProducts, userCanViewProductCost } from "@/lib/financial-product-access";
import { userCanViewQuotationCosting } from "@/lib/quotation-costing-access";

export function useIsViewer(): boolean {
  const user = useAuthStore((s) => s.user);
  return Boolean(user?.roles?.includes("viewer"));
}

export function useCanAction(permission: string, requireFinancial = false): boolean {
  const allowed = usePermission(permission);
  const hasFinancial = useFinancialAccess();
  const isViewer = useIsViewer();

  if (isViewer) return false;
  if (!allowed) return false;
  if (requireFinancial && !hasFinancial) return false;

  return true;
}

export function useCanPerformAction(spec: ActionPermissionSpec): boolean {
  return useCanAction(spec.permission, Boolean(spec.requireFinancial));
}

export function normalizeUserRoles(roles: unknown): string[] {
  if (!roles) return [];
  if (Array.isArray(roles)) return roles.map(String);
  if (typeof roles === "object") return Object.values(roles as Record<string, unknown>).map(String);
  return [];
}

export function useIsSuperAdmin(): boolean {
  const user = useAuthStore((s) => s.user);
  return normalizeUserRoles(user?.roles).includes("super-admin");
}

export function useCanViewProductCost(): boolean {
  const user = useAuthStore((s) => s.user);
  return userCanViewProductCost(user);
}

export function useCanViewQuotationCosting(): boolean {
  const user = useAuthStore((s) => s.user);
  return userCanViewQuotationCosting(user);
}

export function useCanManageProducts(): boolean {
  const user = useAuthStore((s) => s.user);
  return userCanManageProducts(user);
}

export function useCanEditCertificate(): boolean {
  const user = useAuthStore((s) => s.user);
  return normalizeUserRoles(user?.roles).some((role) => ["super-admin", "director"].includes(role));
}

export function useCanDeleteCertificate(): boolean {
  return useIsSuperAdmin();
}
