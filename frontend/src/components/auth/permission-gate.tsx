"use client";

import { useCanPerformAction } from "@/hooks/use-can-action";
import type { ActionPermissionSpec } from "@/lib/action-permissions";

type PermissionGateProps = {
  children: React.ReactNode;
  fallback?: React.ReactNode;
} & (
  | { permission: string; requireFinancial?: boolean; action?: never }
  | { action: ActionPermissionSpec; permission?: never; requireFinancial?: never }
);

/** Hides children when the user lacks permission (returns null by default). */
export function PermissionGate({
  permission,
  requireFinancial = false,
  action,
  children,
  fallback = null,
}: PermissionGateProps) {
  const spec: ActionPermissionSpec = action ?? { permission: permission ?? "", requireFinancial };
  const allowed = useCanPerformAction(spec) && Boolean(action || permission);

  if (!allowed) return <>{fallback}</>;
  return <>{children}</>;
}
