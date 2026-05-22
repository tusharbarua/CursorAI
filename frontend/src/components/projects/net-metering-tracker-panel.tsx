"use client";

import { Badge } from "@/components/ui/badge";
import { formatDate } from "@/lib/format";
import type { NetMeteringTracker } from "@/types/projects";

const steps = [
  { key: "application_submitted_at", label: "Application submitted" },
  { key: "survey_date", label: "Survey" },
  { key: "approval_date", label: "Approval" },
  { key: "inspection_date", label: "Inspection" },
  { key: "meter_installation_date", label: "Meter installation" },
  { key: "synchronization_date", label: "Synchronization" },
  { key: "final_approval_date", label: "Final approval" },
] as const;

export function NetMeteringTrackerPanel({ tracker }: { tracker?: NetMeteringTracker | null }) {
  if (!tracker) {
    return <p className="text-sm text-muted-foreground">Net metering tracker not initialized.</p>;
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-3">
        <Badge className="capitalize">{tracker.application_status.replace(/_/g, " ")}</Badge>
        {tracker.utility_provider && (
          <span className="text-sm text-muted-foreground">Utility: {tracker.utility_provider}</span>
        )}
        {tracker.next_reminder_date && (
          <span className="text-sm text-amber-600">
            Reminder: {formatDate(tracker.next_reminder_date)}
          </span>
        )}
      </div>
      <ol className="space-y-2">
        {steps.map((step) => {
          const date = tracker[step.key as keyof NetMeteringTracker] as string | null | undefined;
          return (
            <li key={step.key} className="flex items-center justify-between rounded-md border px-3 py-2 text-sm">
              <span>{step.label}</span>
              <span className={date ? "font-medium text-emerald-700" : "text-muted-foreground"}>
                {date ? formatDate(date) : "Pending"}
              </span>
            </li>
          );
        })}
      </ol>
    </div>
  );
}
