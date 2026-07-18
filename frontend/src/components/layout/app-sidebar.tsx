"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { Sun } from "lucide-react";
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarGroup,
  SidebarGroupContent,
  SidebarGroupLabel,
  SidebarHeader,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
} from "@/components/ui/sidebar";
import { useFinancialAccess } from "@/hooks/use-permission";
import { userHasExecutiveDashboard } from "@/lib/default-home-route";
import { mainNavItems } from "@/lib/navigation";
import { useAuthStore } from "@/stores/auth-store";

export function AppSidebar() {
  const pathname = usePathname();
  const hasFinancial = useFinancialAccess();
  const user = useAuthStore((s) => s.user);

  const visibleItems = mainNavItems.filter((item) => {
    if (item.requireFinancial && !hasFinancial) return false;
    if (item.href === "/" && !userHasExecutiveDashboard(user)) return false;
    if (user?.roles?.includes("super-admin")) return true;
    if (item.href === "/reports") {
      return Boolean(
        user?.permissions?.includes("reporting.reports.view") ||
          user?.permissions?.includes("reporting.daily-conveyance.view")
      );
    }
    return Boolean(user?.permissions?.includes(item.permission));
  });

  return (
    <Sidebar collapsible="icon">
      <SidebarHeader>
        <SidebarMenu>
          <SidebarMenuItem>
            <SidebarMenuButton size="lg" asChild>
              <Link href="/">
                <div className="flex aspect-square size-8 items-center justify-center rounded-lg bg-sidebar-primary text-sidebar-primary-foreground">
                  <Sun className="size-4" />
                </div>
                <div className="grid flex-1 text-left text-sm leading-tight">
                  <span className="truncate font-semibold">Alektra Renewable</span>
                  <span className="truncate text-xs text-sidebar-foreground/70">
                    Solar EPC ERP
                  </span>
                </div>
              </Link>
            </SidebarMenuButton>
          </SidebarMenuItem>
        </SidebarMenu>
      </SidebarHeader>
      <SidebarContent>
        <SidebarGroup>
          <SidebarGroupLabel>Modules</SidebarGroupLabel>
          <SidebarGroupContent>
            <SidebarMenu>
              {visibleItems.map((item) => {
                const isActive =
                  item.href === "/"
                    ? pathname === "/"
                    : pathname.startsWith(item.href);

                return (
                  <SidebarMenuItem key={item.href}>
                    <SidebarMenuButton
                      asChild
                      isActive={isActive}
                      tooltip={item.title}
                    >
                      <Link href={item.href}>
                        <item.icon />
                        <span>{item.title}</span>
                      </Link>
                    </SidebarMenuButton>
                  </SidebarMenuItem>
                );
              })}
            </SidebarMenu>
          </SidebarGroupContent>
        </SidebarGroup>
      </SidebarContent>
      <SidebarFooter>
        <p className="px-2 text-center text-[10px] text-sidebar-foreground/50 group-data-[collapsible=icon]:hidden">
          © {new Date().getFullYear()} Alektra Renewable
        </p>
      </SidebarFooter>
    </Sidebar>
  );
}
