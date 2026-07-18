import {
  BarChart3,
  Bus,
  FileSpreadsheet,
  FolderKanban,
  LineChart,
  type LucideIcon,
} from "lucide-react";

export interface ReportCard {
  title: string;
  description: string;
  href: string;
  permission: string;
  icon: LucideIcon;
  /** When true, card is shown but not navigable yet */
  comingSoon?: boolean;
}

export const reportCards: ReportCard[] = [
  {
    title: "Daily Conveyance Report",
    description: "Track daily travel expenses, submit monthly reports, and export PDFs.",
    href: "/reports/daily-conveyance",
    permission: "reporting.daily-conveyance.view",
    icon: Bus,
  },
  {
    title: "Financial Reports",
    description: "P&L, cash flow, and ledger summaries across modules.",
    href: "/reports/financial",
    permission: "reporting.reports.view",
    icon: LineChart,
    comingSoon: true,
  },
  {
    title: "Sales Analytics",
    description: "Quotations, invoices, and conversion trends.",
    href: "/reports/sales",
    permission: "reporting.reports.view",
    icon: BarChart3,
    comingSoon: true,
  },
  {
    title: "Project Reports",
    description: "EPC progress, cost tracking, and milestone summaries.",
    href: "/reports/projects",
    permission: "reporting.reports.view",
    icon: FolderKanban,
    comingSoon: true,
  },
  {
    title: "Custom Export",
    description: "Build and download custom Excel or PDF extracts.",
    href: "/reports/export",
    permission: "reporting.reports.view",
    icon: FileSpreadsheet,
    comingSoon: true,
  },
];
