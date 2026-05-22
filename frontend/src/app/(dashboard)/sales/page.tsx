import Link from "next/link";
import { FileSpreadsheet, Receipt, Target, Truck, Users } from "lucide-react";
import { PageHeader } from "@/components/shared/page-header";
import { Card, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";

const modules = [
  {
    title: "Customers",
    description: "Customer master, credit limits, AR ledger, and aging",
    href: "/sales/customers",
    icon: Users,
  },
  {
    title: "Quotations",
    description: "Solar EPC proposals, PDF export, approval & conversion",
    href: "/sales/quotations",
    icon: FileSpreadsheet,
  },
  {
    title: "Invoices",
    description: "Mushak VAT invoices, progress billing, payments & AR aging",
    href: "/sales/invoices",
    icon: Receipt,
  },
  {
    title: "Delivery challans",
    description: "Material dispatch, delivery status & linked invoices",
    href: "/sales/delivery-challans",
    icon: Truck,
  },
  {
    title: "Leads",
    description: "Pipeline, site surveys, and lead conversion",
    href: "/sales/leads",
    icon: Target,
  },
];

export default function SalesPage() {
  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Sales & CRM"
        description="Leads, customers, quotations, invoices, and payment collection"
      />
      <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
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
