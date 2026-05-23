"use client";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { PermissionGate } from "@/components/auth/permission-gate";
import { formatDate } from "@/lib/format";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import type { DocumentVersion } from "@/types/documents";

export function DocumentVersionHistory({
  versions,
  onRestore,
  restoring,
}: {
  versions: DocumentVersion[];
  onRestore: (versionId: number) => void;
  restoring?: boolean;
}) {
  if (!versions.length) {
    return <p className="text-sm text-muted-foreground">No version history.</p>;
  }

  return (
    <ol className="space-y-2">
      {versions
        .slice()
        .sort((a, b) => b.version_number - a.version_number)
        .map((v) => (
          <li key={v.id} className="flex items-center justify-between rounded-md border px-3 py-2 text-sm">
            <div>
              <span className="font-mono font-medium">v{v.version_number}</span>
              {v.is_current && (
                <Badge className="ml-2 bg-emerald-600">Current</Badge>
              )}
              {v.change_notes && (
                <p className="text-xs text-muted-foreground italic">{v.change_notes}</p>
              )}
              <p className="text-xs text-muted-foreground">
                {v.uploader?.name ?? "Unknown"} · {v.created_at ? formatDate(v.created_at.slice(0, 10)) : ""}
              </p>
            </div>
            {!v.is_current && onRestore && (
              <PermissionGate action={ACTION_PERMISSIONS.document.restore}>
                <Button size="sm" variant="outline" disabled={restoring} onClick={() => onRestore(v.id)}>
                  Restore
                </Button>
              </PermissionGate>
            )}
          </li>
        ))}
    </ol>
  );
}
