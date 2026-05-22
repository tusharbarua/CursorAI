"use client";

import { AlertTriangle, CheckCircle2 } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import type { ProjectDocumentChecklist } from "@/types/documents";

const statusIcon: Record<string, React.ReactNode> = {
  missing: <AlertTriangle className="h-4 w-4 text-amber-500" />,
  uploaded: <CheckCircle2 className="h-4 w-4 text-blue-500" />,
  submitted: <CheckCircle2 className="h-4 w-4 text-emerald-500" />,
  approved: <CheckCircle2 className="h-4 w-4 text-emerald-600" />,
  rejected: <AlertTriangle className="h-4 w-4 text-red-500" />,
  expired: <AlertTriangle className="h-4 w-4 text-red-600" />,
};

export function NetMeteringChecklistDashboard({
  items,
}: {
  items: ProjectDocumentChecklist[];
}) {
  const required = items.filter((i) => i.is_required);
  const complete = required.filter((i) => ["uploaded", "submitted", "approved"].includes(i.status)).length;
  const pct = required.length ? Math.round((complete / required.length) * 100) : 0;

  return (
    <div className="space-y-4">
      <div>
        <div className="mb-1 flex justify-between text-sm">
          <span>Net metering submission readiness</span>
          <span className="font-medium">{pct}%</span>
        </div>
        <div className="h-2 overflow-hidden rounded-full bg-muted">
          <div className="h-full bg-emerald-600 transition-all" style={{ width: `${pct}%` }} />
        </div>
      </div>
      <ul className="space-y-2">
        {items.map((item) => (
          <li key={item.id} className="flex items-center justify-between rounded-md border px-3 py-2 text-sm">
            <div className="flex items-center gap-2">
              {statusIcon[item.status]}
              <span>{item.item_label}</span>
            </div>
            <Badge variant="outline" className="capitalize">
              {item.status}
            </Badge>
          </li>
        ))}
      </ul>
    </div>
  );
}
