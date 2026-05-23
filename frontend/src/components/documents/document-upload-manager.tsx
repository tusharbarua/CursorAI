"use client";

import { useCallback, useState } from "react";
import { AlertCircle, CheckCircle2, RefreshCw, Upload } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { DOCUMENT_CATEGORIES } from "@/types/documents";

export interface UploadFileState {
  id: string;
  name: string;
  progress: number;
  status: "pending" | "uploading" | "done" | "error";
  error?: string;
}

interface DocumentUploadManagerProps {
  onUpload: (
    files: File[],
    category: string,
    onProgress?: (percent: number) => void
  ) => Promise<void>;
  loading?: boolean;
}

export function DocumentUploadManager({ onUpload, loading }: DocumentUploadManagerProps) {
  const [category, setCategory] = useState("site_photos");
  const [dragOver, setDragOver] = useState(false);
  const [uploads, setUploads] = useState<UploadFileState[]>([]);

  const updateUpload = useCallback((id: string, patch: Partial<UploadFileState>) => {
    setUploads((prev) => prev.map((u) => (u.id === id ? { ...u, ...patch } : u)));
  }, []);

  const handleFiles = useCallback(
    async (fileList: FileList | null) => {
      if (!fileList?.length) return;

      const files = Array.from(fileList);
      const batchId = crypto.randomUUID();
      const entries: UploadFileState[] = files.map((file) => ({
        id: `${batchId}-${file.name}`,
        name: file.name,
        progress: 0,
        status: "uploading",
      }));

      setUploads((prev) => [...entries, ...prev]);

      try {
        await onUpload(files, category, (percent) => {
          entries.forEach((entry) => updateUpload(entry.id, { progress: percent }));
        });
        entries.forEach((entry) => updateUpload(entry.id, { progress: 100, status: "done" }));
      } catch {
        entries.forEach((entry) =>
          updateUpload(entry.id, { status: "error", error: "Upload failed. Click retry." })
        );
      }
    },
    [category, onUpload, updateUpload]
  );

  const retryFailed = async (entry: UploadFileState, fileInput: HTMLInputElement | null) => {
    if (!fileInput?.files?.length) return;
    const file = Array.from(fileInput.files).find((f) => f.name === entry.name);
    if (!file) return;

    updateUpload(entry.id, { status: "uploading", progress: 0, error: undefined });
    try {
      await onUpload([file], category, (percent) => updateUpload(entry.id, { progress: percent }));
      updateUpload(entry.id, { progress: 100, status: "done" });
    } catch {
      updateUpload(entry.id, { status: "error", error: "Upload failed again." });
    }
  };

  return (
    <div className="space-y-4">
      <div className="space-y-2">
        <Label>Document category</Label>
        <Select value={category} onValueChange={setCategory}>
          <SelectTrigger>
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {DOCUMENT_CATEGORIES.map((c) => (
              <SelectItem key={c.value} value={c.value}>
                {c.label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      <div
        className={`flex flex-col items-center justify-center rounded-lg border-2 border-dashed p-10 transition-colors ${
          dragOver ? "border-emerald-500 bg-emerald-50/50" : "border-muted-foreground/30"
        }`}
        onDragOver={(e) => {
          e.preventDefault();
          setDragOver(true);
        }}
        onDragLeave={() => setDragOver(false)}
        onDrop={(e) => {
          e.preventDefault();
          setDragOver(false);
          void handleFiles(e.dataTransfer.files);
        }}
      >
        <Upload className="mb-3 h-10 w-10 text-emerald-600" />
        <p className="text-sm font-medium">Drag & drop files here</p>
        <p className="mb-4 text-xs text-muted-foreground">PDF, images, DWG, Excel — multi-file supported</p>
        <Button variant="outline" disabled={loading} asChild>
          <label className="cursor-pointer">
            Browse files
            <input
              type="file"
              className="hidden"
              multiple
              onChange={(e) => void handleFiles(e.target.files)}
            />
          </label>
        </Button>
      </div>

      {uploads.length > 0 && (
        <ul className="space-y-2">
          {uploads.map((upload) => (
            <li key={upload.id} className="rounded-md border px-3 py-2 text-sm">
              <div className="mb-1 flex items-center justify-between gap-2">
                <span className="truncate font-medium">{upload.name}</span>
                {upload.status === "done" && <CheckCircle2 className="size-4 text-emerald-600" />}
                {upload.status === "error" && <AlertCircle className="size-4 text-destructive" />}
              </div>
              {(upload.status === "uploading" || upload.status === "pending") && (
                <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                  <div
                    className="h-full bg-emerald-600 transition-all"
                    style={{ width: `${upload.progress}%` }}
                  />
                </div>
              )}
              {upload.status === "error" && (
                <div className="mt-2 flex items-center justify-between gap-2">
                  <span className="text-xs text-destructive">{upload.error}</span>
                  <Button size="sm" variant="outline" asChild>
                    <label className="cursor-pointer">
                      <RefreshCw className="mr-1 size-3" />
                      Retry
                      <input
                        type="file"
                        className="hidden"
                        onChange={(e) => void retryFailed(upload, e.target)}
                      />
                    </label>
                  </Button>
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
