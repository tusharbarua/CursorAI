"use client";

import { useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, Paperclip } from "lucide-react";
import { useParams } from "next/navigation";
import { useMemo, useRef, useState } from "react";
import { ExpenseLineFields } from "@/components/project-expenses/expense-line-fields";
import { UnsavedEntryDialog } from "@/components/project-expenses/unsaved-dialog";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Textarea } from "@/components/ui/textarea";
import { useUnsavedGuard } from "@/hooks/use-unsaved-guard";
import { createExpense } from "@/lib/project-expense-api";
import { formatBdt } from "@/lib/format";
import {
  EXPENSE_TYPE_OPTIONS,
  type ExpenseLineInput,
  type ExpenseType,
} from "@/types/project-expenses";
import { toast } from "sonner";
import { isAxiosError } from "axios";

const today = () => new Date().toISOString().slice(0, 10);

function emptyLine(type: ExpenseType): ExpenseLineInput {
  return type === "manpower"
    ? { person_name: "", description: "", amount: 0 }
    : { description: "", amount: 0 };
}

function newClientRequestId(): string {
  if (typeof crypto !== "undefined" && "randomUUID" in crypto) {
    return crypto.randomUUID();
  }
  return `${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

export default function NewExpensePage() {
  const params = useParams();
  const projectId = Number(params.projectId);
  const queryClient = useQueryClient();
  const clientRequestId = useRef(newClientRequestId());
  const submitLock = useRef(false);

  const [entryDate, setEntryDate] = useState(today());
  const [expenseType, setExpenseType] = useState<ExpenseType>("material");
  const [remarks, setRemarks] = useState("");
  const [lines, setLines] = useState<ExpenseLineInput[]>([emptyLine("material")]);
  const [attachments, setAttachments] = useState<File[]>([]);
  const [saving, setSaving] = useState(false);
  const [isSaved, setIsSaved] = useState(false);
  const [duplicateOpen, setDuplicateOpen] = useState(false);

  const total = useMemo(() => lines.reduce((sum, l) => sum + (l.amount || 0), 0), [lines]);
  const isDirty =
    !isSaved &&
    Boolean(
      remarks || attachments.length || lines.some((l) => l.description || l.amount || l.person_name)
    );

  const { dialogOpen, setDialogOpen, requestNavigation, confirmDiscard, navigateWithoutGuard } =
    useUnsavedGuard(isDirty);

  const handleSave = async (force = false) => {
    if (submitLock.current || saving || isSaved) return;

    const validLines = lines.filter((l) => l.description.trim());
    if (!validLines.length) {
      toast.error("Add at least one detail line");
      return;
    }

    submitLock.current = true;
    setSaving(true);

    try {
      await createExpense(projectId, {
        entry_date: entryDate,
        expense_type: expenseType,
        remarks: remarks || undefined,
        lines: validLines,
        attachments,
        force,
        client_request_id: clientRequestId.current,
      });

      setIsSaved(true);
      setDuplicateOpen(false);
      setDialogOpen(false);
      await queryClient.invalidateQueries({ queryKey: ["project-expense-dashboard", projectId] });
      await queryClient.invalidateQueries({ queryKey: ["project-expense-daily", projectId] });
      toast.success("Expense saved successfully");
      navigateWithoutGuard(`/projects/expenses/${projectId}`);
    } catch (err) {
      submitLock.current = false;
      if (
        isAxiosError(err) &&
        err.response?.status === 409 &&
        (err.response?.data?.errors?.duplicate_warning || err.response?.data?.duplicate_warning)
      ) {
        setDuplicateOpen(true);
        return;
      }
      toast.error(
        isAxiosError(err) ? (err.response?.data?.message ?? "Could not save expense") : "Could not save expense"
      );
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="flex flex-1 flex-col p-4 pb-28 sm:p-6">
      <div className="mb-4 flex items-center gap-3">
        <Button
          type="button"
          variant="outline"
          size="icon"
          className="h-11 w-11"
          onClick={() => requestNavigation(`/projects/expenses/${projectId}`)}
        >
          <ArrowLeft className="h-4 w-4" />
        </Button>
        <div>
          <h1 className="text-lg font-semibold">Add Expense</h1>
          <p className="text-sm text-muted-foreground">Total: {formatBdt(total)}</p>
        </div>
      </div>

      <div
        className="space-y-4"
        onKeyDown={(e) => {
          if (e.key === "Enter" && (e.target as HTMLElement).tagName !== "TEXTAREA") {
            e.preventDefault();
          }
        }}
      >
        <div className="grid gap-4 sm:grid-cols-2">
          <div className="space-y-1">
            <Label>Date</Label>
            <Input type="date" value={entryDate} onChange={(e) => setEntryDate(e.target.value)} className="h-11" />
          </div>
          <div className="space-y-1">
            <Label>Expense Type</Label>
            <Select
              value={expenseType}
              onValueChange={(v) => {
                const type = v as ExpenseType;
                setExpenseType(type);
                setLines([emptyLine(type)]);
              }}
            >
              <SelectTrigger className="h-11">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {EXPENSE_TYPE_OPTIONS.map((opt) => (
                  <SelectItem key={opt.value} value={opt.value}>{opt.label}</SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        </div>

        <ExpenseLineFields expenseType={expenseType} lines={lines} onChange={setLines} />

        <div className="rounded-lg border bg-red-50/50 p-4 dark:bg-red-950/20">
          <Label>Total Cost in BDT</Label>
          <p className="text-2xl font-bold tabular-nums text-red-600">{formatBdt(total)}</p>
        </div>

        <div className="space-y-1">
          <Label>Remarks / Notes</Label>
          <Textarea value={remarks} onChange={(e) => setRemarks(e.target.value)} rows={2} />
        </div>

        <div className="space-y-2">
          <Label>Receipt / Attachment</Label>
          <label className="flex h-11 cursor-pointer items-center justify-center gap-2 rounded-lg border border-dashed">
            <Paperclip className="h-4 w-4" />
            <span className="text-sm">Upload receipt, invoice, or photo</span>
            <input
              type="file"
              className="hidden"
              multiple
              accept="image/*,.pdf"
              onChange={(e) => setAttachments(Array.from(e.target.files ?? []))}
            />
          </label>
          {attachments.length > 0 && (
            <p className="text-xs text-muted-foreground">{attachments.length} file(s) selected</p>
          )}
        </div>
      </div>

      <div className="fixed inset-x-0 bottom-0 border-t bg-background/95 p-4 backdrop-blur">
        <div className="mx-auto flex w-full max-w-md justify-center">
          <Button
            type="button"
            className="h-12 w-full max-w-sm bg-red-600 hover:bg-red-500"
            onClick={() => handleSave()}
            disabled={saving || isSaved}
          >
            {saving ? "Saving…" : "Save Expense"}
          </Button>
        </div>
      </div>

      <UnsavedEntryDialog
        open={dialogOpen}
        onOpenChange={setDialogOpen}
        onSave={() => handleSave()}
        onDiscard={confirmDiscard}
        saving={saving}
      />

      <Dialog open={duplicateOpen} onOpenChange={setDuplicateOpen}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>Duplicate entry detected</DialogTitle>
            <DialogDescription>
              This entry closely matches one you saved recently. Do you still want to save it?
            </DialogDescription>
          </DialogHeader>
          <DialogFooter className="flex flex-row justify-end gap-2">
            <Button type="button" variant="outline" onClick={() => setDuplicateOpen(false)}>
              Cancel
            </Button>
            <Button type="button" onClick={() => handleSave(true)} disabled={saving}>
              Save Anyway
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
