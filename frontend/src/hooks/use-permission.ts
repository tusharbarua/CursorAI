"use client";

import { useAuthStore } from "@/stores/auth-store";

export function usePermission(permission: string): boolean {
  const user = useAuthStore((s) => s.user);
  if (!user?.permissions) return false;
  if (user.roles?.includes("super-admin")) return true;
  return user.permissions.includes(permission);
}

export function useFinancialAccess(): boolean {
  const user = useAuthStore((s) => s.user);
  if (user?.roles?.includes("super-admin")) return true;
  return Boolean(user?.has_financial_access);
}
