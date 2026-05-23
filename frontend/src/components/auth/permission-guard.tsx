"use client";

import { usePermission, useFinancialAccess } from "@/hooks/use-permission";
import { useIsViewer } from "@/hooks/use-can-action";
import { UnauthorizedState } from "@/components/shared/unauthorized-state";

export function PermissionGuard({
  permission,
  requireFinancial = false,
  children,
  fallback,
}: {
  permission: string;
  requireFinancial?: boolean;
  children: React.ReactNode;
  fallback?: React.ReactNode;
}) {
  const allowed = usePermission(permission);
  const hasFinancial = useFinancialAccess();
  const isViewer = useIsViewer();

  if (isViewer || !allowed || (requireFinancial && !hasFinancial)) {
    return (
      fallback ?? (
        <UnauthorizedState
          permission={permission}
          showDashboardLink={false}
          description={
            requireFinancial && !hasFinancial
              ? "Financial access is required for this action."
              : "You do not have permission to perform this action."
          }
        />
      )
    );
  }

  return <>{children}</>;
}
