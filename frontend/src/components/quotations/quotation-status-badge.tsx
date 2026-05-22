import { Badge } from "@/components/ui/badge";
import type { QuotationStatus } from "@/types/quotations";

const config: Record<
  QuotationStatus,
  { label: string; variant: "default" | "secondary" | "destructive" | "outline" }
> = {
  draft: { label: "Draft", variant: "secondary" },
  sent: { label: "Sent", variant: "outline" },
  under_review: { label: "Under Review", variant: "outline" },
  approved: { label: "Approved", variant: "default" },
  rejected: { label: "Rejected", variant: "destructive" },
  expired: { label: "Expired", variant: "secondary" },
  converted: { label: "Converted", variant: "default" },
};

export function QuotationStatusBadge({ status }: { status: QuotationStatus }) {
  const c = config[status] ?? { label: status, variant: "outline" as const };
  return (
    <Badge variant={c.variant} className={status === "approved" ? "bg-emerald-600" : ""}>
      {c.label}
    </Badge>
  );
}
