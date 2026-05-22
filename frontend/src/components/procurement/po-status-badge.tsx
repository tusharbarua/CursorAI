import { Badge } from "@/components/ui/badge";
import type { PurchaseOrderStatus } from "@/types/procurement";

const config: Record<
  PurchaseOrderStatus,
  { label: string; variant: "default" | "secondary" | "destructive" | "outline" }
> = {
  draft: { label: "Draft", variant: "secondary" },
  pending_approval: { label: "Pending Approval", variant: "outline" },
  approved: { label: "Approved", variant: "default" },
  sent: { label: "Sent", variant: "outline" },
  partial_received: { label: "Partially Received", variant: "outline" },
  received: { label: "Fully Received", variant: "default" },
  closed: { label: "Closed", variant: "secondary" },
  cancelled: { label: "Cancelled", variant: "destructive" },
};

export function PoStatusBadge({ status }: { status: PurchaseOrderStatus }) {
  const c = config[status] ?? { label: status, variant: "outline" as const };
  return (
    <Badge
      variant={c.variant}
      className={
        status === "approved" || status === "received"
          ? "bg-emerald-600"
          : status === "cancelled"
            ? ""
            : ""
      }
    >
      {c.label}
    </Badge>
  );
}
