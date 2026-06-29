"use client";

import { cn } from "@/lib/utils";

export function ProgressBattery({ percent, className }: { percent: number; className?: string }) {
  const clamped = Math.max(0, Math.min(100, percent));

  return (
    <div className={cn("flex items-center gap-2", className)}>
      <div className="relative h-5 w-24 rounded-md border-2 border-emerald-600/80 bg-muted/50 p-0.5">
        <div
          className="h-full rounded-sm bg-gradient-to-r from-emerald-500 to-emerald-400 transition-all duration-300"
          style={{ width: `${clamped}%` }}
        />
        <div className="absolute right-0.5 top-1/2 h-2 w-0.5 -translate-y-1/2 rounded-full bg-emerald-700/60" />
      </div>
      <span className="text-xs font-medium tabular-nums text-emerald-700 dark:text-emerald-400">
        {clamped}%
      </span>
    </div>
  );
}
