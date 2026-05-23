"use client";

import { usePathname } from "next/navigation";
import { useRouteAccess } from "@/hooks/use-permission";
import { UnauthorizedState } from "@/components/shared/unauthorized-state";
import { Skeleton } from "@/components/ui/skeleton";
import { useAuthBootstrap } from "@/hooks/use-auth-bootstrap";

export function RoutePermissionGuard({ children }: { children: React.ReactNode }) {
  const pathname = usePathname();
  const { isLoading } = useAuthBootstrap();
  const { allowed, requiredPermission, requiresFinancial } = useRouteAccess(pathname);

  if (isLoading) {
    return (
      <div className="flex flex-1 flex-col gap-4 p-6">
        <Skeleton className="h-8 w-64" />
        <Skeleton className="h-40 w-full" />
      </div>
    );
  }

  if (!allowed) {
    return (
      <UnauthorizedState
        permission={requiredPermission}
        description={
          requiresFinancial
            ? "This area requires financial access. Contact your administrator if you need access."
            : "You do not have permission to view this page."
        }
      />
    );
  }

  return <>{children}</>;
}
