"use client";

import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { AlertCircle, Download, RefreshCw, Trash2 } from "lucide-react";
import { PermissionGate } from "@/components/auth/permission-gate";
import { useSignedDocumentUrl } from "@/hooks/use-signed-document-url";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { triggerSignedDownload } from "@/lib/documents-api";
import type { ProjectDocument } from "@/types/documents";

export function DocumentPreviewModal({
  projectId,
  document,
  open,
  onOpenChange,
  onDelete,
  deleting,
}: {
  projectId: number;
  document: ProjectDocument | null;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onDelete?: (doc: ProjectDocument) => void;
  deleting?: boolean;
}) {
  const { url, loading, error, refresh, filename } = useSignedDocumentUrl(
    projectId,
    document?.id,
    "preview",
    open && Boolean(document)
  );

  if (!document) return null;

  const isImage = document.mime_type?.startsWith("image/");
  const isPdf = document.mime_type === "application/pdf";

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-4xl">
        <DialogHeader>
          <DialogTitle className="flex items-center justify-between gap-4">
            <span className="truncate">{document.name}</span>
            <div className="flex shrink-0 gap-2">
              <Button
                size="sm"
                variant="outline"
                disabled={loading || !url}
                onClick={() => {
                  if (url) {
                    triggerSignedDownload({ url, expires_at: "", filename: filename ?? document.original_filename });
                  }
                }}
              >
                <Download className="mr-1 size-4" />
                Download
              </Button>
              {onDelete && (
                <PermissionGate action={ACTION_PERMISSIONS.document.delete}>
                  <Button
                    size="sm"
                    variant="destructive"
                    disabled={deleting}
                    onClick={() => onDelete(document)}
                  >
                    <Trash2 className="mr-1 size-4" />
                    Delete
                  </Button>
                </PermissionGate>
              )}
              <Button size="sm" variant="ghost" disabled={loading} onClick={() => void refresh()}>
                <RefreshCw className={`size-4 ${loading ? "animate-spin" : ""}`} />
              </Button>
            </div>
          </DialogTitle>
        </DialogHeader>

        <div className="min-h-[400px]">
          {loading && (
            <div className="space-y-3">
              <Skeleton className="h-[70vh] w-full" />
              <p className="text-sm text-muted-foreground">Fetching secure preview link…</p>
            </div>
          )}

          {!loading && error && (
            <div className="flex flex-col items-center justify-center gap-3 py-16 text-center">
              <AlertCircle className="size-10 text-destructive" />
              <p className="text-sm text-muted-foreground">{error}</p>
              <Button variant="outline" onClick={() => void refresh()}>
                Retry
              </Button>
            </div>
          )}

          {!loading && !error && url && isPdf && (
            <iframe src={url} title={document.name} className="h-[70vh] w-full rounded border" />
          )}

          {!loading && !error && url && isImage && (
            <img src={url} alt={document.name} className="mx-auto max-h-[70vh] rounded" />
          )}

          {!loading && !error && url && !isPdf && !isImage && (
            <div className="flex flex-col items-center gap-3 py-16 text-center">
              <p className="text-sm text-muted-foreground">
                Inline preview is not available for this file type (e.g. DWG/CAD). Use download instead.
              </p>
              <Button
                variant="outline"
                onClick={() => triggerSignedDownload({ url, expires_at: "", filename: filename ?? document.original_filename })}
              >
                Download file
              </Button>
            </div>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}
