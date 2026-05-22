"use client";

import type { PurchaseOrderApproval } from "@/types/procurement";
import { formatDate } from "@/lib/format";

const actionLabels: Record<string, string> = {
  submitted: "Submitted for approval",
  approved: "Approved",
  rejected: "Rejected",
  revision_requested: "Revision requested",
  sent: "Sent to supplier",
};

export function PoApprovalTimeline({ approvals }: { approvals: PurchaseOrderApproval[] }) {
  if (!approvals?.length) {
    return <p className="text-sm text-muted-foreground">No approval activity yet.</p>;
  }

  return (
    <ol className="relative space-y-6 border-l border-border pl-6">
      {approvals.map((a) => (
        <li key={a.id} className="relative">
          <span className="absolute -left-[29px] flex h-3 w-3 rounded-full bg-emerald-600 ring-4 ring-background" />
          <div className="flex flex-col gap-1">
            <p className="text-sm font-medium">
              {actionLabels[a.action] ?? a.action}
              {a.approval_level && (
                <span className="ml-2 text-xs font-normal capitalize text-muted-foreground">
                  ({a.approval_level})
                </span>
              )}
            </p>
            {a.user && (
              <p className="text-xs text-muted-foreground">By {a.user.name}</p>
            )}
            {a.comments && (
              <p className="text-sm text-muted-foreground italic">&ldquo;{a.comments}&rdquo;</p>
            )}
            <p className="text-xs text-muted-foreground">
              {formatDate(a.created_at.slice(0, 10))}
            </p>
          </div>
        </li>
      ))}
    </ol>
  );
}
