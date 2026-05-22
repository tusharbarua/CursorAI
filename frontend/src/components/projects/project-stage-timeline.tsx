"use client";

import { Badge } from "@/components/ui/badge";
import { formatDate } from "@/lib/format";
import type { ProjectStage } from "@/types/projects";

const statusColor: Record<string, string> = {
  pending: "bg-muted text-muted-foreground",
  in_progress: "bg-emerald-100 text-emerald-800",
  completed: "bg-emerald-600 text-white",
  skipped: "bg-amber-100 text-amber-800",
};

export function ProjectStageTimeline({ stages }: { stages: ProjectStage[] }) {
  const sorted = [...stages].sort((a, b) => a.stage_number - b.stage_number);

  return (
    <div className="overflow-x-auto pb-2">
      <div className="flex min-w-max gap-2">
        {sorted.map((stage) => (
          <div
            key={stage.id}
            className={`flex w-36 flex-col rounded-lg border p-3 ${
              stage.status === "in_progress" ? "border-emerald-500 ring-1 ring-emerald-500/30" : ""
            }`}
          >
            <span className="text-xs text-muted-foreground">Stage {stage.stage_number}</span>
            <span className="text-sm font-medium leading-tight">{stage.stage_name}</span>
            <Badge className={`mt-2 w-fit capitalize ${statusColor[stage.status] ?? ""}`} variant="outline">
              {stage.status.replace(/_/g, " ")}
            </Badge>
            {stage.target_date && (
              <span className="mt-1 text-[10px] text-muted-foreground">
                Target: {formatDate(stage.target_date)}
              </span>
            )}
          </div>
        ))}
      </div>
    </div>
  );
}
