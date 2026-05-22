import Link from "next/link";
import { BookOpen, FileSpreadsheet, Scale } from "lucide-react";
import { PageHeader } from "@/components/shared/page-header";
import { Card, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";

const modules = [
  {
    title: "Chart of Accounts",
    description: "Manage assets, liabilities, income, and expense accounts",
    href: "/accounting/chart-of-accounts",
    icon: BookOpen,
  },
  {
    title: "Journal Entries",
    description: "Manual journals, posting, reversals, double-entry",
    href: "/accounting/journal-entries",
    icon: FileSpreadsheet,
  },
  {
    title: "Trial Balance",
    description: "View debit/credit balances across all accounts",
    href: "/accounting/journal-entries?tab=trial-balance",
    icon: Scale,
  },
];

export default function AccountingPage() {
  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Accounting"
        description="Double-entry general ledger for Alektra Renewable — BDT, 15% VAT"
      />
      <div className="grid gap-4 md:grid-cols-3">
        {modules.map((m) => (
          <Link key={m.href} href={m.href}>
            <Card className="h-full transition-colors hover:border-emerald-500/50 hover:bg-muted/30">
              <CardHeader>
                <m.icon className="mb-2 h-8 w-8 text-emerald-600" />
                <CardTitle className="text-lg">{m.title}</CardTitle>
                <CardDescription>{m.description}</CardDescription>
              </CardHeader>
            </Card>
          </Link>
        ))}
      </div>
    </div>
  );
}
