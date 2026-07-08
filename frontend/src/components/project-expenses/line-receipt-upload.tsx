"use client";

import { Paperclip, X } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";

const ACCEPT = "image/jpeg,image/png,image/webp,image/jpg,.pdf,application/pdf";

export function LineReceiptUpload({
  file,
  onChange,
  id,
}: {
  file?: File | null;
  onChange: (file: File | null) => void;
  id: string;
}) {
  return (
    <div className="space-y-1">
      <Label htmlFor={id} className="text-xs text-muted-foreground">
        Receipt
      </Label>
      {file ? (
        <div className="flex items-center gap-2 rounded-md border bg-background px-2 py-1.5">
          <Paperclip className="h-3.5 w-3.5 shrink-0 text-muted-foreground" />
          <span className="min-w-0 flex-1 truncate text-xs">{file.name}</span>
          <Button
            type="button"
            variant="ghost"
            size="icon"
            className="h-7 w-7 shrink-0"
            onClick={() => onChange(null)}
            aria-label="Remove receipt"
          >
            <X className="h-3.5 w-3.5" />
          </Button>
        </div>
      ) : (
        <label
          htmlFor={id}
          className="flex h-10 cursor-pointer items-center justify-center gap-1.5 rounded-md border border-dashed px-2 text-xs text-muted-foreground hover:bg-muted/40"
        >
          <Paperclip className="h-3.5 w-3.5" />
          <span>Upload</span>
        </label>
      )}
      <input
        id={id}
        type="file"
        className="hidden"
        accept={ACCEPT}
        onChange={(e) => onChange(e.target.files?.[0] ?? null)}
      />
    </div>
  );
}
