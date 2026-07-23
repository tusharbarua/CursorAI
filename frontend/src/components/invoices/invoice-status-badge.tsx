import { Badge } from "@/components/ui/badge";

type BadgeVariant = "default" | "secondary" | "destructive" | "outline";

const documentConfig: Record<string, { label: string; variant: BadgeVariant }> = {
  draft: { label: "Draft", variant: "secondary" },
  submitted: { label: "Submitted", variant: "outline" },
  approved: { label: "Approved", variant: "outline" },
  rejected: { label: "Rejected", variant: "destructive" },
  posted: { label: "Posted", variant: "default" },
  cancelled: { label: "Cancelled", variant: "secondary" },
  voided: { label: "Voided", variant: "secondary" },
  reversed: { label: "Reversed", variant: "secondary" },
};

const paymentConfig: Record<string, { label: string; variant: BadgeVariant }> = {
  unpaid: { label: "Unpaid", variant: "outline" },
  partially_paid: { label: "Partially Paid", variant: "outline" },
  partial: { label: "Partially Paid", variant: "outline" },
  paid: { label: "Paid", variant: "default" },
  overpaid: { label: "Overpaid", variant: "outline" },
  partially_refunded: { label: "Partially Refunded", variant: "secondary" },
  refunded: { label: "Refunded", variant: "secondary" },
};

export function InvoiceDocumentStatusBadge({ status }: { status?: string | null }) {
  const key = (status || "draft").toLowerCase();
  const c = documentConfig[key] ?? { label: status || "Draft", variant: "outline" as const };
  return <Badge variant={c.variant}>{c.label}</Badge>;
}

export function InvoicePaymentStatusBadge({ status }: { status?: string | null }) {
  const key = (status || "unpaid").toLowerCase();
  const c = paymentConfig[key] ?? { label: status || "Unpaid", variant: "outline" as const };
  return (
    <Badge
      variant={c.variant}
      className={key === "paid" ? "bg-emerald-600" : key === "overdue" ? "bg-red-600" : ""}
    >
      {c.label}
    </Badge>
  );
}

/** @deprecated Prefer document + payment badges */
export function InvoiceStatusBadge({ status }: { status: string }) {
  if (["draft", "submitted", "approved", "rejected", "posted", "cancelled", "voided", "reversed"].includes(status)) {
    return <InvoiceDocumentStatusBadge status={status} />;
  }
  return <InvoicePaymentStatusBadge status={status} />;
}
