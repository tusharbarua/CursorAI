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
  /** Minimum view permission to show nav item */
  permission: string;
  requireFinancial?: boolean;
}

export const mainNavItems: NavItem[] = [
  {
    title: "Dashboard",
    href: "/",
    icon: LayoutDashboard,
    description: "KPIs and overview",
    permission: "reporting.dashboard.view",
  },
  {
    title: "Accounting",
    href: "/accounting",
    icon: Calculator,
    description: "Ledger, journals, reports",
    permission: "accounting.chart-of-accounts.view",
    requireFinancial: true,
  },
  {
    title: "Sales",
    href: "/sales",
    icon: ShoppingCart,
    description: "CRM, quotations, invoices",
    permission: "sales.customers.view",
  },
  {
    title: "Inventory",
    href: "/inventory",
    icon: Warehouse,
    description: "Stock, warehouses, products",
    permission: "inventory.products.view",
  },
  {
    title: "Procurement",
    href: "/procurement",
    icon: Truck,
    description: "PO, suppliers, GRN",
    permission: "procurement.purchase-orders.view",
  },
  {
    title: "Projects",
    href: "/projects",
    icon: FolderOpen,
    description: "EPC lifecycle & tasks",
    permission: "projects.projects.view",
  },
  {
    title: "Documents",
    href: "/documents",
    icon: FileText,
    description: "Files & versioning",
    permission: "documents.documents.view",
  },
  {
    title: "Solar Tools",
    href: "/solar-tools",
    icon: Sun,
    description: "PV costing, BOM, ROI",
    permission: "solar.calculators.view",
  },
  {
    title: "HR",
    href: "/hr",
    icon: Users,
    description: "Payroll, attendance",
    permission: "hr.employees.view",
  },
  {
    title: "Reports",
    href: "/reports",
    icon: BarChart3,
    description: "Cross-module analytics",
    permission: "reporting.reports.view",
  },
  {
    title: "Settings",
    href: "/settings",
    icon: Settings,
    description: "Organization & users",
    permission: "core.settings.view",
  },
];

export function getNavItemByHref(href: string): NavItem | undefined {
  return mainNavItems.find((item) => item.href === href);
}
