"use client";

import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import type { ProjectDocument } from "@/types/documents";

export function DocumentPreviewModal({
  document,
  open,
  onOpenChange,
  previewUrl,
}: {
  document: ProjectDocument | null;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  previewUrl?: string | null;
}) {
  if (!document) return null;

  const isImage = document.mime_type?.startsWith("image/");
  const isPdf = document.mime_type === "application/pdf";

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-4xl">
        <DialogHeader>
          <DialogTitle>{document.name}</DialogTitle>
        </DialogHeader>
        <div className="min-h-[400px]">
          {previewUrl && isPdf && (
            <iframe src={previewUrl} title={document.name} className="h-[70vh] w-full rounded border" />
          )}
          {previewUrl && isImage && (
            <img src={previewUrl} alt={document.name} className="mx-auto max-h-[70vh] rounded" />
          )}
          {previewUrl && !isPdf && !isImage && (
            <p className="text-sm text-muted-foreground">
              Preview not available for this file type. Use download instead.
            </p>
          )}
          {!previewUrl && (
            <p className="text-sm text-muted-foreground">Loading preview…</p>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}
