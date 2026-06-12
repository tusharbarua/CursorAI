"use client";

import { useAuthStore } from "@/stores/auth-store";
import { normalizeUserRoles } from "@/hooks/use-can-action";

const APPROVAL_ROLES = ["super-admin", "director"];

export function userCanApproveProjectStage(user: { roles?: unknown } | null | undefined): boolean {
  return normalizeUserRoles(user?.roles).some((role) => APPROVAL_ROLES.includes(role));
}

export function useCanApproveProjectStage(): boolean {
  const user = useAuthStore((s) => s.user);
  return userCanApproveProjectStage(user);
}
