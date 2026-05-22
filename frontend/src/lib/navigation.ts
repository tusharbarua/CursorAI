import {
  BarChart3,
  Calculator,
  FileText,
  FolderOpen,
  LayoutDashboard,
  Package,
  Settings,
  ShoppingCart,
  Sun,
  Truck,
  Users,
  Warehouse,
  type LucideIcon,
} from "lucide-react";

export interface NavItem {
  title: string;
  href: string;
  icon: LucideIcon;
  description?: string;
}

export const mainNavItems: NavItem[] = [
  {
    title: "Dashboard",
    href: "/",
    icon: LayoutDashboard,
    description: "KPIs and overview",
  },
  {
    title: "Accounting",
    href: "/accounting",
    icon: Calculator,
    description: "Ledger, journals, reports",
  },
  {
    title: "Sales",
    href: "/sales",
    icon: ShoppingCart,
    description: "CRM, quotations, invoices",
  },
  {
    title: "Inventory",
    href: "/inventory",
    icon: Warehouse,
    description: "Stock, warehouses, products",
  },
  {
    title: "Procurement",
    href: "/procurement",
    icon: Truck,
    description: "PO, suppliers, GRN",
  },
  {
    title: "Projects",
    href: "/projects",
    icon: FolderOpen,
    description: "EPC lifecycle & tasks",
  },
  {
    title: "Documents",
    href: "/documents",
    icon: FileText,
    description: "Files & versioning",
  },
  {
    title: "Solar Tools",
    href: "/solar-tools",
    icon: Sun,
    description: "PV costing, BOM, ROI",
  },
  {
    title: "HR",
    href: "/hr",
    icon: Users,
    description: "Payroll, attendance",
  },
  {
    title: "Reports",
    href: "/reports",
    icon: BarChart3,
    description: "Cross-module analytics",
  },
  {
    title: "Settings",
    href: "/settings",
    icon: Settings,
    description: "Organization & users",
  },
];

export function getNavItemByHref(href: string): NavItem | undefined {
  return mainNavItems.find((item) => item.href === href);
}
