"use client";

import { useAuthStore } from "@/stores/auth-store";
import { useFinancialAccess, usePermission } from "@/hooks/use-permission";
import type { ActionPermissionSpec } from "@/lib/action-permissions";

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
