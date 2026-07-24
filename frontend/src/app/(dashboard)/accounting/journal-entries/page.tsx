"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus, RotateCcw, Send } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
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
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { Textarea } from "@/components/ui/textarea";
import api from "@/lib/api";
import { getApiErrorMessage } from "@/lib/api-error";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { formatBdt, formatDate } from "@/lib/format";
import type {
  ApiSuccessResponse,
  ChartOfAccount,
  JournalEntry,
  PaginatedResponse,
} from "@/types/api";
import type { Customer, Supplier } from "@/types/crm";
import type { Project } from "@/types/projects";

interface JournalLineForm {
  account_id: string;
  debit: string;
  credit: string;
  description: string;
  customer_id: string;
  supplier_id: string;
  project_id: string;
}

const emptyLine = (): JournalLineForm => ({
  account_id: "",
  debit: "",
  credit: "",
  description: "",
  customer_id: "",
  supplier_id: "",
  project_id: "",
});

export default function JournalEntriesPage() {
  const queryClient = useQueryClient();
  const [open, setOpen] = useState(false);
  const [entryDate, setEntryDate] = useState(new Date().toISOString().slice(0, 10));
  const [narration, setNarration] = useState("");
  const [lines, setLines] = useState<JournalLineForm[]>([emptyLine(), emptyLine()]);

  const { data: entries, isLoading } = useQuery({
    queryKey: ["journal-entries"],
    queryFn: async () => {
      const { data } = await api.get<PaginatedResponse<JournalEntry>>(
        "/accounting/journal-entries",
        { params: { per_page: 50, sort: "-entry_date" } }
      );
      return data.data;
    },
  });

  const { data: accounts } = useQuery({
    queryKey: ["chart-of-accounts", "flat"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<ChartOfAccount[]>>(
        "/accounting/chart-of-accounts",
        { params: { flat: true } }
      );
      return data.data;
    },
  });

  const { data: customers } = useQuery({
    queryKey: ["journal-customers"],
    queryFn: async () => {
      const { data } = await api.get<PaginatedResponse<Customer>>("/sales/customers", {
        params: { per_page: 100 },
      });
      return data.data;
    },
    enabled: open,
  });

  const { data: suppliers } = useQuery({
    queryKey: ["journal-suppliers"],
    queryFn: async () => {
      const { data } = await api.get<PaginatedResponse<Supplier>>("/procurement/suppliers", {
        params: { per_page: 100 },
      });
      return data.data;
    },
    enabled: open,
  });

  const { data: projects } = useQuery({
    queryKey: ["journal-projects"],
    queryFn: async () => {
      const { data } = await api.get<PaginatedResponse<Project>>("/projects", {
        params: { per_page: 100 },
      });
      return data.data;
    },
    enabled: open,
  });

  const createMutation = useMutation({
    mutationFn: async () => {
      await api.post("/accounting/journal-entries", {
        entry_date: entryDate,
        narration,
        lines: lines.map((l, i) => ({
          account_id: Number(l.account_id),
          debit: parseFloat(l.debit) || 0,
          credit: parseFloat(l.credit) || 0,
          description: l.description || `Line ${i + 1}`,
          customer_id: l.customer_id ? Number(l.customer_id) : undefined,
          supplier_id: l.supplier_id ? Number(l.supplier_id) : undefined,
          project_id: l.project_id ? Number(l.project_id) : undefined,
        })),
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["journal-entries"] });
      toast.success("Journal entry saved as draft");
      setOpen(false);
      setLines([emptyLine(), emptyLine()]);
      setNarration("");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to save journal")),
  });

  const postMutation = useMutation({
    mutationFn: async (id: number) => {
      await api.post(`/accounting/journal-entries/${id}/post`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["journal-entries"] });
      toast.success("Journal posted to ledger");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Post failed")),
  });

  const reverseMutation = useMutation({
    mutationFn: async (id: number) => {
      await api.post(`/accounting/journal-entries/${id}/reverse`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["journal-entries"] });
      toast.success("Entry reversed");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Reverse failed")),
  });

  const updateLine = (idx: number, patch: Partial<JournalLineForm>) => {
    const next = [...lines];
    next[idx] = { ...next[idx], ...patch };
    setLines(next);
  };

  const addLine = () => setLines([...lines, emptyLine()]);

  const totalDebit = lines.reduce((s, l) => s + (parseFloat(l.debit) || 0), 0);
  const totalCredit = lines.reduce((s, l) => s + (parseFloat(l.credit) || 0), 0);
  const balanced = Math.abs(totalDebit - totalCredit) < 0.0001;

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Journal Entries"
        description="Double-entry journals — debits must equal credits before posting"
      >
        <PermissionGate action={ACTION_PERMISSIONS.accounting.journalCreate}>
          <Button onClick={() => setOpen(true)} className="bg-emerald-600 hover:bg-emerald-500">
            <Plus className="mr-2 h-4 w-4" />
            New journal
          </Button>
        </PermissionGate>
      </PageHeader>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Entry #</TableHead>
              <TableHead>Date</TableHead>
              <TableHead>Narration</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Debit</TableHead>
              <TableHead className="text-right">Credit</TableHead>
              <TableHead className="text-right">Actions</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={7} className="text-center text-muted-foreground">
                  Loading…
                </TableCell>
              </TableRow>
            )}
            {entries?.map((entry) => (
              <TableRow key={entry.id}>
                <TableCell className="font-mono">{entry.entry_number}</TableCell>
                <TableCell>{formatDate(entry.entry_date)}</TableCell>
                <TableCell className="max-w-xs truncate">{entry.narration}</TableCell>
                <TableCell>
                  <Badge
                    variant={
                      entry.status === "posted"
                        ? "default"
                        : entry.status === "reversed"
                          ? "secondary"
                          : "outline"
                    }
                  >
                    {entry.status}
                  </Badge>
                </TableCell>
                <TableCell className="text-right tabular-nums">
                  {formatBdt(entry.total_debit)}
                </TableCell>
                <TableCell className="text-right tabular-nums">
                  {formatBdt(entry.total_credit)}
                </TableCell>
                <TableCell className="text-right">
                  {entry.status === "draft" && (
                    <PermissionGate action={ACTION_PERMISSIONS.accounting.journalPost}>
                      <Button
                        size="sm"
                        variant="outline"
                        onClick={() => postMutation.mutate(entry.id)}
                      >
                        <Send className="mr-1 h-3 w-3" />
                        Post
                      </Button>
                    </PermissionGate>
                  )}
                  {entry.status === "posted" && (
                    <PermissionGate action={ACTION_PERMISSIONS.accounting.journalReverse}>
                      <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => reverseMutation.mutate(entry.id)}
                      >
                        <RotateCcw className="mr-1 h-3 w-3" />
                        Reverse
                      </Button>
                    </PermissionGate>
                  )}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent className="max-w-4xl max-h-[90vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>Manual journal entry</DialogTitle>
          </DialogHeader>
          <div className="grid gap-4">
            <div className="grid grid-cols-2 gap-4">
              <div className="space-y-2">
                <Label>Entry date</Label>
                <Input
                  type="date"
                  value={entryDate}
                  onChange={(e) => setEntryDate(e.target.value)}
                />
              </div>
            </div>
            <div className="space-y-2">
              <Label>Narration</Label>
              <Textarea value={narration} onChange={(e) => setNarration(e.target.value)} />
            </div>
            <div className="space-y-3">
              <Label>Lines</Label>
              {lines.map((line, idx) => (
                <div key={idx} className="space-y-2 rounded-md border p-3">
                  <div className="grid grid-cols-12 gap-2 items-end">
                    <div className="col-span-5">
                      <Select
                        value={line.account_id}
                        onValueChange={(v) => updateLine(idx, { account_id: v })}
                      >
                        <SelectTrigger>
                          <SelectValue placeholder="Account" />
                        </SelectTrigger>
                        <SelectContent>
                          {accounts?.map((a) => (
                            <SelectItem key={a.id} value={String(a.id)}>
                              {a.code} — {a.name}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                    </div>
                    <div className="col-span-2">
                      <Input
                        placeholder="Debit"
                        type="number"
                        value={line.debit}
                        onChange={(e) => updateLine(idx, { debit: e.target.value })}
                      />
                    </div>
                    <div className="col-span-2">
                      <Input
                        placeholder="Credit"
                        type="number"
                        value={line.credit}
                        onChange={(e) => updateLine(idx, { credit: e.target.value })}
                      />
                    </div>
                    <div className="col-span-3">
                      <Input
                        placeholder="Description"
                        value={line.description}
                        onChange={(e) => updateLine(idx, { description: e.target.value })}
                      />
                    </div>
                  </div>
                  <div className="grid grid-cols-3 gap-2">
                    <Select
                      value={line.customer_id || "__none"}
                      onValueChange={(v) =>
                        updateLine(idx, {
                          customer_id: v === "__none" ? "" : v,
                          supplier_id: v === "__none" ? line.supplier_id : "",
                        })
                      }
                    >
                      <SelectTrigger>
                        <SelectValue placeholder="Customer (optional)" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="__none">No customer</SelectItem>
                        {customers?.map((c) => (
                          <SelectItem key={c.id} value={String(c.id)}>
                            {c.code ? `${c.code} — ${c.name}` : c.name}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                    <Select
                      value={line.supplier_id || "__none"}
                      onValueChange={(v) =>
                        updateLine(idx, {
                          supplier_id: v === "__none" ? "" : v,
                          customer_id: v === "__none" ? line.customer_id : "",
                        })
                      }
                    >
                      <SelectTrigger>
                        <SelectValue placeholder="Supplier (optional)" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="__none">No supplier</SelectItem>
                        {suppliers?.map((s) => (
                          <SelectItem key={s.id} value={String(s.id)}>
                            {s.code ? `${s.code} — ${s.name}` : s.name}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                    <Select
                      value={line.project_id || "__none"}
                      onValueChange={(v) =>
                        updateLine(idx, { project_id: v === "__none" ? "" : v })
                      }
                    >
                      <SelectTrigger>
                        <SelectValue placeholder="Project (optional)" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="__none">No project</SelectItem>
                        {projects?.map((p) => (
                          <SelectItem key={p.id} value={String(p.id)}>
                            {p.name}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                </div>
              ))}
              <Button type="button" variant="outline" size="sm" onClick={addLine}>
                Add line
              </Button>
              <p className={`text-sm ${balanced ? "text-emerald-600" : "text-red-500"}`}>
                Debit {formatBdt(totalDebit)} / Credit {formatBdt(totalCredit)}
                {!balanced && " — must balance"}
              </p>
            </div>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setOpen(false)}>
              Cancel
            </Button>
            <Button
              disabled={!balanced || createMutation.isPending}
              onClick={() => createMutation.mutate()}
            >
              Save draft
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
