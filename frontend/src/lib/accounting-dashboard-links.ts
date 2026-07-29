export interface DashboardLinkTarget {
  key: string;
  label?: string;
  href?: string | null;
}

const DASHBOARD_HREFS: Record<string, string> = {
  ar_total: "/accounting/customers?filter=open_active",
  total_ar: "/accounting/customers?filter=open_active",
  accounts_receivable: "/accounting/customers?filter=open_active",
  ar_current: "/accounting/ageing?tab=ar&focus=current",
  current_ar: "/accounting/ageing?tab=ar&focus=current",
  ar_overdue: "/accounting/ageing?tab=ar&focus=overdue",
  overdue_ar: "/accounting/ageing?tab=ar&focus=overdue",
  customer_advances: "/accounting/advances",
  draft_invoices: "/sales/invoices?status=draft",
  pending_billing: "/accounting/customers?filter=pending_billing",
  draft_vendor_bills: "/procurement/vendor-bills?status=draft",
  unapplied_receipts: "/accounting/advances",
  missing_fy: "/accounting/settings/financial-years",
  missing_financial_year: "/accounting/settings/financial-years",
  missing_account_mappings: "/accounting/settings",
};

const DASHBOARD_LABEL_HREFS: Record<string, string> = {
  "total ar": "/accounting/customers?filter=open_active",
  "accounts receivable": "/accounting/customers?filter=open_active",
  "current ar": "/accounting/ageing?tab=ar&focus=current",
  "overdue ar": "/accounting/ageing?tab=ar&focus=overdue",
  "overdue receivables": "/accounting/ageing?tab=ar&focus=overdue",
  "customer advances": "/accounting/advances",
  "draft invoices": "/sales/invoices?status=draft",
  "pending billing": "/accounting/customers?filter=pending_billing",
  "draft vendor bills": "/procurement/vendor-bills?status=draft",
  "unapplied receipts": "/accounting/advances",
  "missing fy": "/accounting/settings/financial-years",
  "missing account mappings": "/accounting/settings",
};

/**
 * Known dashboard cards have canonical destinations so their query parameters
 * always correspond to filters supported by the destination pages.
 */
export function resolveDashboardCardHref(card: DashboardLinkTarget): string | null {
  return (
    DASHBOARD_HREFS[card.key] ??
    (card.label ? DASHBOARD_LABEL_HREFS[card.label.trim().toLowerCase()] : undefined) ??
    card.href ??
    null
  );
}
