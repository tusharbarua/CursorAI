import {
  BookOpen,
  FileSpreadsheet,
  Scale,
  Users,
  Settings2,
  LayoutDashboard,
  Landmark,
  BarChart3,
  Wallet,
  Clock,
  Receipt,
  Banknote,
  HandCoins,
  type LucideIcon,
} from "lucide-react";

export interface AccountingSubModule {
  title: string;
  description: string;
  href: string;
  icon: LucideIcon;
}

export const accountingSubModules: AccountingSubModule[] = [
  {
    title: "Dashboard",
    description: "AR, AP, cash, VAT and work queue",
    href: "/accounting",
    icon: LayoutDashboard,
  },
  {
    title: "Receivables",
    description: "Open balances, advances, pending billing, ledgers",
    href: "/accounting/customers",
    icon: Users,
  },
  {
    title: "Record Receipt",
    description: "Invoice payment or customer advance",
    href: "/accounting/receipts/new",
    icon: Banknote,
  },
  {
    title: "Customer Advances",
    description: "Unapplied receipts and allocate to invoices",
    href: "/accounting/advances",
    icon: HandCoins,
  },
  {
    title: "Payables",
    description: "Supplier ledgers and outstanding AP",
    href: "/accounting/suppliers",
    icon: Landmark,
  },
  {
    title: "Chart of Accounts",
    description: "Assets, liabilities, income, and expenses",
    href: "/accounting/chart-of-accounts",
    icon: BookOpen,
  },
  {
    title: "Journal Entries",
    description: "Manual journals, posting, reversals",
    href: "/accounting/journal-entries",
    icon: FileSpreadsheet,
  },
  {
    title: "Trial Balance",
    description: "Debit and credit balances as of a date",
    href: "/accounting/trial-balance",
    icon: Scale,
  },
  {
    title: "Reports",
    description: "Profit & loss, balance sheet, cash flow",
    href: "/accounting/reports",
    icon: BarChart3,
  },
  {
    title: "Banking",
    description: "Bank accounts, transfers, reconciliation",
    href: "/accounting/banking",
    icon: Wallet,
  },
  {
    title: "Ageing",
    description: "AR and AP ageing buckets",
    href: "/accounting/ageing",
    icon: Clock,
  },
  {
    title: "Tax Registers",
    description: "VAT sales, purchases, and liability",
    href: "/accounting/tax-registers",
    icon: Receipt,
  },
  {
    title: "Settings",
    description: "Default accounts, tax codes, financial years",
    href: "/accounting/settings",
    icon: Settings2,
  },
  {
    title: "Financial Years & Periods",
    description: "Active FY, monthly periods, open/close controls",
    href: "/accounting/settings/financial-years",
    icon: Clock,
  },
  {
    title: "Fixed Assets",
    description: "Asset register (BDT; FX posting deferred)",
    href: "/accounting/fixed-assets",
    icon: Landmark,
  },
];
