import { AuthGuard } from "@/components/auth/auth-guard";
import { RoutePermissionGuard } from "@/components/auth/route-permission-guard";
import { AppHeader } from "@/components/layout/app-header";
import { AppSidebar } from "@/components/layout/app-sidebar";
import { ErrorBoundary } from "@/components/shared/error-boundary";
import { SidebarInset, SidebarProvider } from "@/components/ui/sidebar";

export default function DashboardLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  return (
    <AuthGuard>
      <SidebarProvider>
        <AppSidebar />
        <SidebarInset>
          <AppHeader />
          <ErrorBoundary>
            <RoutePermissionGuard>{children}</RoutePermissionGuard>
          </ErrorBoundary>
        </SidebarInset>
      </SidebarProvider>
    </AuthGuard>
  );
}
