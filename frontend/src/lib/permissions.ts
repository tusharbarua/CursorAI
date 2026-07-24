/**
 * Frontend route permissions aligned with backend config/route_permissions.php view actions.
 */
export interface RoutePermissionRule {
  /** Longest prefix match wins when sorted by prefix length descending */
  prefix: string;
  permission: string;
  requireFinancial?: boolean;
}

export const routePermissionRules: RoutePermissionRule[] = [
  { prefix: "/settings/users", permission: "core.users.view" },
  { prefix: "/settings/roles", permission: "core.roles.view" },
  { prefix: "/settings/quotation-template", permission: "sales.quotations.view" },
  { prefix: "/settings/quotation-signature", permission: "sales.quotations.view" },
  { prefix: "/settings/quotation-terms", permission: "sales.quotations.view" },
  { prefix: "/sales/invoices", permission: "sales.invoices.view", requireFinancial: true },
  { prefix: "/sales/quotations", permission: "sales.quotations.view" },
  { prefix: "/sales/customers", permission: "sales.customers.view" },
  { prefix: "/sales/delivery-challans", permission: "sales.delivery-challans.view" },
  { prefix: "/procurement/vendor-bills", permission: "procurement.vendor-bills.view", requireFinancial: true },
  { prefix: "/procurement/purchase-orders", permission: "procurement.purchase-orders.view" },
  { prefix: "/procurement/suppliers", permission: "sales.suppliers.view" },
  { prefix: "/procurement/grn", permission: "procurement.purchase-orders.view" },
  { prefix: "/procurement/supplier-quotations", permission: "procurement.purchase-orders.view" },
  { prefix: "/accounting/journal-entries", permission: "accounting.journal-entries.view", requireFinancial: true },
  { prefix: "/accounting/chart-of-accounts", permission: "accounting.chart-of-accounts.view", requireFinancial: true },
  { prefix: "/accounting/customers", permission: "accounting.customers.view", requireFinancial: true },
  { prefix: "/accounting/receipts", permission: "accounting.receipts.view", requireFinancial: true },
  { prefix: "/accounting/advances", permission: "accounting.receipts.view", requireFinancial: true },
  { prefix: "/accounting/suppliers", permission: "accounting.suppliers.view", requireFinancial: true },
  { prefix: "/accounting/reports", permission: "accounting.reports.view", requireFinancial: true },
  { prefix: "/accounting/trial-balance", permission: "accounting.reports.view", requireFinancial: true },
  { prefix: "/accounting/banking", permission: "accounting.bank-accounts.view", requireFinancial: true },
  { prefix: "/accounting/ageing", permission: "accounting.customers.view", requireFinancial: true },
  { prefix: "/accounting/ledger", permission: "accounting.reports.view", requireFinancial: true },
  { prefix: "/accounting/settings/financial-years", permission: "core.financial-years.view", requireFinancial: true },
  { prefix: "/accounting/settings", permission: "accounting.account-mappings.view", requireFinancial: true },
  { prefix: "/accounting/fixed-assets", permission: "accounting.reports.view", requireFinancial: true },
  { prefix: "/projects/expenses", permission: "projects.project-expenses.view" },
  { prefix: "/projects/certificates", permission: "projects.installation-certificates.view" },
  { prefix: "/projects", permission: "projects.projects.view" },
  { prefix: "/documents", permission: "documents.documents.view" },
  { prefix: "/inventory", permission: "inventory.products.view" },
  { prefix: "/procurement", permission: "procurement.purchase-orders.view" },
  { prefix: "/sales", permission: "sales.customers.view" },
  { prefix: "/accounting", permission: "accounting.dashboard.view", requireFinancial: true },
  { prefix: "/solar-tools", permission: "solar.calculators.view" },
  { prefix: "/hr", permission: "hr.employees.view" },
  { prefix: "/reports/daily-conveyance", permission: "reporting.daily-conveyance.view" },
  { prefix: "/reports", permission: "reporting.reports.view" },
  { prefix: "/settings", permission: "core.settings.view" },
  { prefix: "/", permission: "reporting.dashboard.view" },
];

export function resolveRoutePermission(pathname: string): RoutePermissionRule | null {
  const normalized = pathname.split("?")[0] || "/";
  const sorted = [...routePermissionRules].sort((a, b) => b.prefix.length - a.prefix.length);

  for (const rule of sorted) {
    if (rule.prefix === "/") {
      if (normalized === "/") return rule;
      continue;
    }
    if (normalized === rule.prefix || normalized.startsWith(`${rule.prefix}/`)) {
      return rule;
    }
  }

  return null;
}

export function canAccessRoute(
  pathname: string,
  permissions: string[] | undefined,
  roles: string[] | undefined,
  hasFinancialAccess: boolean
): boolean {
  const normalized = pathname.split("?")[0] || "/";

  if (roles?.includes("super-admin")) return true;

  if (normalized === "/") {
    return true;
  }

  // Reports hub: either general reports access or daily conveyance alone.
  if (normalized === "/reports") {
    return Boolean(
      permissions?.includes("reporting.reports.view") ||
        permissions?.includes("reporting.daily-conveyance.view")
    );
  }

  const rule = resolveRoutePermission(pathname);
  if (!rule) return true;

  if (rule.requireFinancial && !hasFinancialAccess) return false;

  return Boolean(permissions?.includes(rule.permission));
}
