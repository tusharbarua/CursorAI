"use client";

import { Download } from "lucide-react";
import { useEffect, useState } from "react";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { fetchAttachmentBlob } from "@/lib/project-expense-api";
import type { ExpenseAttachmentInfo } from "@/types/project-expenses";

export function ReceiptViewerModal({
  open,
  onOpenChange,
  projectId,
  attachment,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  projectId: number;
  attachment: ExpenseAttachmentInfo | null;
}) {
  const [blobUrl, setBlobUrl] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const isPdf = attachment?.mime_type === "application/pdf";
  const isImage = attachment?.mime_type?.startsWith("image/") ?? false;

  useEffect(() => {
    if (!open || !attachment?.id) {
      setBlobUrl(null);
      setError(null);
      return;
    }

    let revoked = false;
    setLoading(true);
    setError(null);

    fetchAttachmentBlob(projectId, attachment.id, false)
      .then((blob) => {
        if (revoked) return;
        const url = URL.createObjectURL(blob);
        setBlobUrl(url);
      })
      .catch(() => {
        if (!revoked) setError("Could not load receipt");
      })
      .finally(() => {
        if (!revoked) setLoading(false);
      });

    return () => {
      revoked = true;
      setBlobUrl((prev) => {
        if (prev) URL.revokeObjectURL(prev);
        return null;
      });
    };
  }, [open, attachment?.id, projectId]);

  const handleDownload = async () => {
    if (!attachment?.id) return;
    try {
      const blob = await fetchAttachmentBlob(projectId, attachment.id, true);
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = attachment.original_file_name || "receipt";
      a.click();
      URL.revokeObjectURL(url);
    } catch {
      setError("Download failed");
    }
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[90vh] max-w-3xl overflow-hidden backdrop-blur-md sm:max-w-2xl">
        <DialogHeader className="flex-row items-center justify-between space-y-0 pr-8">
          <DialogTitle className="truncate text-base">
            {attachment?.original_file_name ?? "Receipt"}
          </DialogTitle>
          {attachment?.id && (
            <Button type="button" variant="outline" size="sm" onClick={handleDownload}>
              <Download className="mr-1.5 h-4 w-4" />
              Download
            </Button>
          )}
        </DialogHeader>
        <div className="flex min-h-[200px] max-h-[70vh] items-center justify-center overflow-auto rounded-lg border bg-muted/30 p-2">
          {loading && <p className="text-sm text-muted-foreground">Loading…</p>}
          {error && <p className="text-sm text-destructive">{error}</p>}
          {!loading && !error && blobUrl && isImage && (
            // eslint-disable-next-line @next/next/no-img-element
            <img
              src={blobUrl}
              alt={attachment?.original_file_name ?? "Receipt"}
              className="max-h-[65vh] max-w-full object-contain"
            />
          )}
          {!loading && !error && blobUrl && isPdf && (
            <iframe
              src={blobUrl}
              title={attachment?.original_file_name ?? "Receipt PDF"}
              className="h-[65vh] w-full rounded border-0 bg-white"
            />
          )}
          {!loading && !error && blobUrl && !isImage && !isPdf && (
            <p className="text-sm text-muted-foreground">Preview not available. Use Download.</p>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}
