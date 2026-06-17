"use client";

import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";

export function QuotationUnsavedDialog({
  open,
  onOpenChange,
  onSave,
  onDiscard,
  saving = false,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onSave: () => void | Promise<void>;
  onDiscard: () => void;
  saving?: boolean;
}) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Unsaved quotation changes</DialogTitle>
          <DialogDescription>
            You have unsaved quotation changes. Please save the quotation before leaving, or discard
            changes.
          </DialogDescription>
        </DialogHeader>
        <DialogFooter className="gap-2 sm:justify-end">
          <Button variant="outline" onClick={() => onOpenChange(false)}>
            Cancel
          </Button>
          <Button variant="destructive" onClick={onDiscard} disabled={saving}>
            Discard Changes
          </Button>
          <Button onClick={onSave} disabled={saving}>
            {saving ? "Saving…" : "Save Quotation"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
