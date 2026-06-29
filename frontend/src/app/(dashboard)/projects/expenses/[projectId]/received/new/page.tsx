"use client";

import { useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, Paperclip } from "lucide-react";
import { useParams } from "next/navigation";
import { useRef, useState } from "react";
import { UnsavedEntryDialog } from "@/components/project-expenses/unsaved-dialog";
import { Button } from "@/components/ui/button";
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
import { createReceived } from "@/lib/project-expense-api";
import { formatBdt } from "@/lib/format";
import { RECEIVED_MEDIUM_OPTIONS, type ReceivedMedium } from "@/types/project-expenses";
import { toast } from "sonner";
import { isAxiosError } from "axios";

const today = () => new Date().toISOString().slice(0, 10);

function newClientRequestId(): string {
  if (typeof crypto !== "undefined" && "randomUUID" in crypto) {
    return crypto.randomUUID();
  }
  return `${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

export default function NewReceivedPage() {
  const params = useParams();
  const projectId = Number(params.projectId);
  const queryClient = useQueryClient();
  const clientRequestId = useRef(newClientRequestId());
  const submitLock = useRef(false);

  const [entryDate, setEntryDate] = useState(today());
  const [amount, setAmount] = useState(0);
  const [medium, setMedium] = useState<ReceivedMedium>("cash");
  const [referenceNo, setReferenceNo] = useState("");
  const [remarks, setRemarks] = useState("");
  const [attachments, setAttachments] = useState<File[]>([]);
  const [saving, setSaving] = useState(false);
  const [isSaved, setIsSaved] = useState(false);

  const isDirty = !isSaved && Boolean(amount || referenceNo || remarks || attachments.length);
  const { dialogOpen, setDialogOpen, requestNavigation, confirmDiscard, navigateWithoutGuard } =
    useUnsavedGuard(isDirty);

  const handleSave = async () => {
    if (submitLock.current || saving || isSaved) return;

    if (amount <= 0) {
      toast.error("Enter a valid amount");
      return;
    }

    submitLock.current = true;
    setSaving(true);

    try {
      await createReceived(projectId, {
        entry_date: entryDate,
        amount,
        medium,
        reference_no: referenceNo || undefined,
        remarks: remarks || undefined,
        attachments,
        client_request_id: clientRequestId.current,
      });

      setIsSaved(true);
      setDialogOpen(false);
      await queryClient.invalidateQueries({ queryKey: ["project-expense-dashboard", projectId] });
      await queryClient.invalidateQueries({ queryKey: ["project-expense-daily", projectId] });
      toast.success("Received amount saved successfully");
      navigateWithoutGuard(`/projects/expenses/${projectId}`);
    } catch (err) {
      submitLock.current = false;
      toast.error(
        isAxiosError(err)
          ? (err.response?.data?.message ?? "Could not save received entry")
          : "Could not save received entry"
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
          <h1 className="text-lg font-semibold">Add Received</h1>
          <p className="text-sm text-muted-foreground">{formatBdt(amount)}</p>
        </div>
      </div>

      <div
        className="space-y-4"
        onKeyDown={(e) => {
          if (e.key === "Enter") e.preventDefault();
        }}
      >
        <div className="space-y-1">
          <Label>Date</Label>
          <Input type="date" value={entryDate} onChange={(e) => setEntryDate(e.target.value)} className="h-11" />
        </div>
        <div className="space-y-1">
          <Label>Amount Received (BDT)</Label>
          <Input
            type="number"
            inputMode="decimal"
            min={0}
            step="0.01"
            value={amount || ""}
            onChange={(e) => setAmount(parseFloat(e.target.value) || 0)}
            className="h-11 tabular-nums"
          />
        </div>
        <div className="space-y-1">
          <Label>Medium</Label>
          <Select value={medium} onValueChange={(v) => setMedium(v as ReceivedMedium)}>
            <SelectTrigger className="h-11">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {RECEIVED_MEDIUM_OPTIONS.map((opt) => (
                <SelectItem key={opt.value} value={opt.value}>{opt.label}</SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className="space-y-1">
          <Label>Reference Number</Label>
          <Input
            value={referenceNo}
            onChange={(e) => setReferenceNo(e.target.value)}
            placeholder="Txn ID, cheque no., note…"
            className="h-11"
          />
        </div>
        <div className="space-y-1">
          <Label>Remarks / Notes</Label>
          <Textarea value={remarks} onChange={(e) => setRemarks(e.target.value)} rows={2} />
        </div>
        <div className="space-y-2">
          <Label>Attachment (optional)</Label>
          <label className="flex h-11 cursor-pointer items-center justify-center gap-2 rounded-lg border border-dashed">
            <Paperclip className="h-4 w-4" />
            <span className="text-sm">Upload proof</span>
            <input
              type="file"
              className="hidden"
              multiple
              accept="image/*,.pdf"
              onChange={(e) => setAttachments(Array.from(e.target.files ?? []))}
            />
          </label>
        </div>
      </div>

      <div className="fixed inset-x-0 bottom-0 border-t bg-background/95 p-4 backdrop-blur">
        <div className="mx-auto flex w-full max-w-md justify-center">
          <Button
            type="button"
            className="h-12 w-full max-w-sm bg-emerald-600 hover:bg-emerald-500"
            onClick={handleSave}
            disabled={saving || isSaved}
          >
            {saving ? "Saving…" : "Save Received"}
          </Button>
        </div>
      </div>

      <UnsavedEntryDialog
        open={dialogOpen}
        onOpenChange={setDialogOpen}
        onSave={handleSave}
        onDiscard={confirmDiscard}
        saving={saving}
        entityLabel="received entry"
      />
    </div>
  );
}
