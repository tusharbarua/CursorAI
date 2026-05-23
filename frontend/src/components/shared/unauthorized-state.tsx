"use client";

import { ShieldAlert } from "lucide-react";
import { Button } from "@/components/ui/button";
import Link from "next/link";

export function UnauthorizedState({
  title = "Access denied",
  description = "You do not have permission to view this page.",
  permission,
  showDashboardLink = true,
}: {
  title?: string;
  description?: string;
  permission?: string | null;
  showDashboardLink?: boolean;
}) {
  return (
    <div className="flex flex-1 flex-col items-center justify-center gap-4 p-12 text-center">
      <div className="flex size-14 items-center justify-center rounded-full bg-destructive/10 text-destructive">
        <ShieldAlert className="size-7" />
      </div>
      <div className="max-w-md space-y-2">
        <h2 className="text-xl font-semibold">{title}</h2>
        <p className="text-sm text-muted-foreground">{description}</p>
        {permission && (
          <p className="font-mono text-xs text-muted-foreground">Required: {permission}</p>
        )}
      </div>
      {showDashboardLink && (
        <Button asChild variant="outline">
          <Link href="/">Return to dashboard</Link>
        </Button>
      )}
    </div>
  );
}
