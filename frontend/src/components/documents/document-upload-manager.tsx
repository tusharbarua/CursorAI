"use client";

import { useCallback, useState } from "react";
import { Upload } from "lucide-react";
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

interface DocumentUploadManagerProps {
  onUpload: (files: File[], category: string) => Promise<void>;
  loading?: boolean;
}

export function DocumentUploadManager({ onUpload, loading }: DocumentUploadManagerProps) {
  const [category, setCategory] = useState("site_photos");
  const [dragOver, setDragOver] = useState(false);

  const handleFiles = useCallback(
    async (fileList: FileList | null) => {
      if (!fileList?.length) return;
      await onUpload(Array.from(fileList), category);
    },
    [category, onUpload]
  );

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
          handleFiles(e.dataTransfer.files);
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
              onChange={(e) => handleFiles(e.target.files)}
            />
          </label>
        </Button>
      </div>
    </div>
  );
}
