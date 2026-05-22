import { Badge } from "@/components/ui/badge";
import type { InvoiceStatus } from "@/types/invoices";

const config: Record<
  InvoiceStatus,
  { label: string; variant: "default" | "secondary" | "destructive" | "outline" }
> = {
  draft: { label: "Draft", variant: "secondary" },
  unpaid: { label: "Unpaid", variant: "outline" },
  posted: { label: "Unpaid", variant: "outline" },
  partial: { label: "Partially Paid", variant: "outline" },
  paid: { label: "Paid", variant: "default" },
  overdue: { label: "Overdue", variant: "destructive" },
  cancelled: { label: "Cancelled", variant: "secondary" },
  refunded: { label: "Refunded", variant: "secondary" },
};

export function InvoiceStatusBadge({ status }: { status: InvoiceStatus }) {
  const c = config[status] ?? { label: status, variant: "outline" as const };
  return (
    <Badge
      variant={c.variant}
      className={
        status === "paid"
          ? "bg-emerald-600"
          : status === "overdue"
            ? "bg-red-600"
            : ""
      }
    >
      {c.label}
    </Badge>
  );
}
