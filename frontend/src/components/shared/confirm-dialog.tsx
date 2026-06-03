"use client";

import type { LucideIcon } from "lucide-react";
import { AlertTriangle } from "lucide-react";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { cn } from "@/lib/utils";

interface ConfirmDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  description: React.ReactNode;
  confirmLabel?: string;
  cancelLabel?: string;
  onConfirm: () => void;
  isConfirming?: boolean;
  icon?: LucideIcon;
  tone?: "danger" | "warning";
}

const toneStyles = {
  danger: {
    iconWrap:
      "bg-rose-50 text-rose-600 ring-1 ring-rose-100 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900/60",
    confirm:
      "bg-rose-600 text-white hover:bg-rose-500 focus-visible:ring-rose-500 dark:bg-rose-600 dark:hover:bg-rose-500",
  },
  warning: {
    iconWrap:
      "bg-amber-50 text-amber-700 ring-1 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-400 dark:ring-amber-900/60",
    confirm:
      "bg-amber-600 text-white hover:bg-amber-500 focus-visible:ring-amber-500 dark:bg-amber-600 dark:hover:bg-amber-500",
  },
} as const;

export function ConfirmDialog({
  open,
  onOpenChange,
  title,
  description,
  confirmLabel = "Confirm",
  cancelLabel = "Cancel",
  onConfirm,
  isConfirming = false,
  icon: Icon = AlertTriangle,
  tone = "danger",
}: ConfirmDialogProps) {
  const styles = toneStyles[tone];

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-md gap-0 overflow-hidden border-0 p-0 shadow-xl sm:rounded-xl">
        <div className="border-b bg-gradient-to-br from-background via-background to-muted/30 px-6 pb-5 pt-6">
          <DialogHeader className="space-y-4 text-left">
            <div
              className={cn(
                "flex h-11 w-11 items-center justify-center rounded-full",
                styles.iconWrap
              )}
            >
              <Icon className="h-5 w-5" aria-hidden />
            </div>
            <div className="space-y-2">
              <DialogTitle className="text-xl font-semibold tracking-tight">{title}</DialogTitle>
              <DialogDescription className="text-sm leading-relaxed text-muted-foreground">
                {description}
              </DialogDescription>
            </div>
          </DialogHeader>
        </div>
        <DialogFooter className="gap-2 border-t bg-muted/20 px-6 py-4 sm:justify-end">
          <Button
            type="button"
            variant="outline"
            className="min-w-[96px] border-border/80 bg-background hover:bg-muted/50"
            disabled={isConfirming}
            onClick={() => onOpenChange(false)}
          >
            {cancelLabel}
          </Button>
          <Button
            type="button"
            className={cn("min-w-[96px] shadow-sm", styles.confirm)}
            disabled={isConfirming}
            onClick={onConfirm}
          >
            {isConfirming ? "Please wait…" : confirmLabel}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
