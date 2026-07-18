"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  ArrowLeft,
  ChevronLeft,
  ChevronRight,
  Download,
  LockOpen,
  Pencil,
  Plus,
  Trash2,
} from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { Fragment, useCallback, useEffect, useMemo, useState } from "react";
import { toast } from "sonner";
import { PageHeader } from "@/components/shared/page-header";
import { SearchInput } from "@/components/shared/search-input";
import { Badge } from "@/components/ui/badge";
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
import {
  Table,
  TableBody,
  TableCell,
  TableFooter,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { Textarea } from "@/components/ui/textarea";
import { useCanPerformAction } from "@/hooks/use-can-action";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import {
  approveDailyConveyanceReport,
  createDailyConveyanceEntries,
  deleteDailyConveyanceEntry,
  downloadDailyConveyancePdf,
  fetchDailyConveyanceDashboard,
  fetchDailyConveyanceEmployees,
  fetchDailyConveyanceEntries,
  rejectDailyConveyanceReport,
  submitDailyConveyanceReport,
  unlockDailyConveyanceReport,
  lockDailyConveyanceReport,
  updateDailyConveyanceEntry,
  type ConveyanceEntryInput,
  type ConveyanceStatus,
  type DailyConveyanceEntry,
  type TransportMeans,
} from "@/lib/daily-conveyance-api";
import { formatBdtLabel } from "@/lib/format";
import { useAuthStore } from "@/stores/auth-store";

const EARLIEST_YEAR = 2026;
const EARLIEST_MONTH = 1;

const TRANSPORT_OPTIONS: { value: TransportMeans; label: string }[] = [
  { value: "cng", label: "CNG" },
  { value: "uber", label: "Uber" },
  { value: "bus", label: "Bus" },
  { value: "train", label: "Train" },
  { value: "other", label: "Other" },
];

const MONTH_OPTIONS = [
  { value: 1, label: "January" },
  { value: 2, label: "February" },
  { value: 3, label: "March" },
  { value: 4, label: "April" },
  { value: 5, label: "May" },
  { value: 6, label: "June" },
  { value: 7, label: "July" },
  { value: 8, label: "August" },
  { value: 9, label: "September" },
  { value: 10, label: "October" },
  { value: 11, label: "November" },
  { value: 12, label: "December" },
];

function emptyEntry(year: number, month: number): ConveyanceEntryInput {
  const today = new Date();
  const inMonth = today.getFullYear() === year && today.getMonth() + 1 === month;
  const day = inMonth ? today.getDate() : 1;
  const date = `${year}-${String(month).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
  return {
    conveyance_date: date,
    started_from: "",
    departure_time: "",
    destination: "",
    arrival_time: "",
    transport_means: "cng",
    other_transport_means: "",
    amount: 0,
    remarks: "",
  };
}

function toTimeInput(value?: string | null): string {
  if (!value) return "";
  return value.length >= 5 ? value.slice(0, 5) : value;
}

function entryFromApi(row: DailyConveyanceEntry): ConveyanceEntryInput {
  return {
    conveyance_date: row.conveyance_date,
    started_from: row.started_from,
    departure_time: toTimeInput(row.departure_time),
    destination: row.destination,
    arrival_time: toTimeInput(row.arrival_time),
    transport_means: row.transport_means,
    other_transport_means: row.other_transport_means ?? "",
    amount: row.amount,
    remarks: row.remarks ?? "",
  };
}

function statusBadge(status: ConveyanceStatus | string) {
  const map: Record<
    string,
    { label: string; variant: "default" | "secondary" | "destructive" | "outline"; className?: string }
  > = {
    draft: { label: "Draft", variant: "secondary" },
    submitted: { label: "Submitted", variant: "outline" },
    approved: { label: "Approved", variant: "default", className: "bg-emerald-600" },
    rejected: { label: "Rejected", variant: "destructive" },
    locked: { label: "Locked", variant: "outline", className: "border-amber-500 text-amber-700" },
  };
  const cfg = map[status] ?? { label: status, variant: "outline" as const };
  return (
    <Badge variant={cfg.variant} className={cfg.className}>
      {cfg.label}
    </Badge>
  );
}

function isPeriodAtEarliest(year: number, month: number) {
  return year === EARLIEST_YEAR && month === EARLIEST_MONTH;
}

function shiftPeriod(year: number, month: number, delta: number) {
  const date = new Date(year, month - 1 + delta, 1);
  return { year: date.getFullYear(), month: date.getMonth() + 1 };
}

function validateEntry(
  row: ConveyanceEntryInput,
  index: number,
  expectedYear?: number,
  expectedMonth?: number
): string | null {
  const prefix = `Entry ${index + 1}:`;
  if (!row.conveyance_date) return `${prefix} date is required`;
  if (row.conveyance_date < "2026-01-01") {
    return `${prefix} date cannot be before January 1, 2026`;
  }
  if (expectedYear && expectedMonth) {
    const [y, m] = row.conveyance_date.split("-").map(Number);
    if (y !== expectedYear || m !== expectedMonth) {
      return `${prefix} date must belong to the selected report month`;
    }
  }
  if (!row.started_from.trim()) return `${prefix} Started From is required`;
  if (!row.departure_time) return `${prefix} Departure time is required`;
  if (!row.destination.trim()) return `${prefix} Destination is required`;
  if (!row.arrival_time) return `${prefix} Arrival time is required`;
  if (!row.transport_means) return `${prefix} Transport means is required`;
  if (row.transport_means === "other" && !row.other_transport_means?.trim()) {
    return `${prefix} Other transport means is required`;
  }
  if (!Number.isFinite(Number(row.amount)) || Number(row.amount) <= 0) {
    return `${prefix} Amount must be greater than zero`;
  }
  if (!/^\d+(\.\d{1,2})?$/.test(String(row.amount))) {
    return `${prefix} Amount may have at most two decimal places`;
  }
  if (Number(row.amount) > 9999999.99) {
    return `${prefix} Amount exceeds the maximum allowed`;
  }
  return null;
}

function apiErrorMessage(error: unknown, fallback: string) {
  const maybe = error as { response?: { data?: { message?: string } }; message?: string };
  return maybe.response?.data?.message || maybe.message || fallback;
}

function confirmIfDirty(
  dirty: boolean,
  message = "You have unsaved conveyance entries. Leaving this page will discard your changes."
): boolean {
  if (!dirty) return true;
  return window.confirm(message);
}

export default function DailyConveyancePage() {
  const router = useRouter();
  const authUser = useAuthStore((s) => s.user);
  const queryClient = useQueryClient();

  const [year, setYear] = useState(() => Math.max(new Date().getFullYear(), EARLIEST_YEAR));
  const [month, setMonth] = useState(() => {
    const now = new Date();
    if (now.getFullYear() < EARLIEST_YEAR) return EARLIEST_MONTH;
    if (now.getFullYear() === EARLIEST_YEAR && now.getMonth() + 1 < EARLIEST_MONTH) {
      return EARLIEST_MONTH;
    }
    return now.getMonth() + 1;
  });
  const [selectedUserId, setSelectedUserId] = useState<number | undefined>(undefined);
  const [employeeSearch, setEmployeeSearch] = useState("");
  const [debouncedSearch, setDebouncedSearch] = useState("");
  const [monthPickerOpen, setMonthPickerOpen] = useState(false);
  const [pickerYear, setPickerYear] = useState(year);
  const [pickerMonth, setPickerMonth] = useState(month);

  const [entryDialogOpen, setEntryDialogOpen] = useState(false);
  const [editingEntry, setEditingEntry] = useState<DailyConveyanceEntry | null>(null);
  const [formRows, setFormRows] = useState<ConveyanceEntryInput[]>([emptyEntry(year, month)]);
  const [formDirty, setFormDirty] = useState(false);

  const [deleteTarget, setDeleteTarget] = useState<DailyConveyanceEntry | null>(null);
  const [rejectOpen, setRejectOpen] = useState(false);
  const [rejectReason, setRejectReason] = useState("");

  const canCreate = useCanPerformAction(ACTION_PERMISSIONS.dailyConveyance.create);
  const canUpdate = useCanPerformAction(ACTION_PERMISSIONS.dailyConveyance.update);
  const canDelete = useCanPerformAction(ACTION_PERMISSIONS.dailyConveyance.delete);
  const canApprove = useCanPerformAction(ACTION_PERMISSIONS.dailyConveyance.approve);
  const canReject = useCanPerformAction(ACTION_PERMISSIONS.dailyConveyance.reject);
  const canExport = useCanPerformAction(ACTION_PERMISSIONS.dailyConveyance.export);

  useEffect(() => {
    const t = window.setTimeout(() => setDebouncedSearch(employeeSearch), 300);
    return () => window.clearTimeout(t);
  }, [employeeSearch]);

  useEffect(() => {
    if (!formDirty) return;
    const onBeforeUnload = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = "";
    };
    window.addEventListener("beforeunload", onBeforeUnload);
    return () => window.removeEventListener("beforeunload", onBeforeUnload);
  }, [formDirty]);

  const periodParams = useMemo(() => {
    const params: { year: number; month: number; user_id?: number } = { year, month };
    if (selectedUserId) params.user_id = selectedUserId;
    return params;
  }, [year, month, selectedUserId]);

  const {
    data: dashboard,
    isLoading: loadingDashboard,
    isError: dashboardError,
    refetch: refetchDashboard,
  } = useQuery({
    queryKey: ["daily-conveyance-dashboard", periodParams],
    queryFn: () => fetchDailyConveyanceDashboard(periodParams),
  });

  const {
    data: entriesData,
    isLoading: loadingEntries,
    isError: entriesError,
    refetch: refetchEntries,
  } = useQuery({
    queryKey: ["daily-conveyance-entries", periodParams],
    queryFn: () => fetchDailyConveyanceEntries(periodParams),
  });

  const { data: employees = [] } = useQuery({
    queryKey: ["daily-conveyance-employees", debouncedSearch],
    queryFn: () => fetchDailyConveyanceEmployees(debouncedSearch),
    enabled: Boolean(dashboard?.can_view_all),
  });

  const invalidateAll = useCallback(() => {
    queryClient.invalidateQueries({ queryKey: ["daily-conveyance-dashboard"] });
    queryClient.invalidateQueries({ queryKey: ["daily-conveyance-entries"] });
  }, [queryClient]);

  const createMutation = useMutation({
    mutationFn: createDailyConveyanceEntries,
    onSuccess: (res) => {
      toast.success(res.message || "Entries saved");
      setEntryDialogOpen(false);
      setFormDirty(false);
      setEditingEntry(null);
      invalidateAll();
    },
    onError: (err) => toast.error(apiErrorMessage(err, "Failed to save entries")),
  });

  const updateMutation = useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: ConveyanceEntryInput }) =>
      updateDailyConveyanceEntry(id, payload),
    onSuccess: (res) => {
      toast.success(res.message || "Entry updated");
      setEntryDialogOpen(false);
      setFormDirty(false);
      setEditingEntry(null);
      invalidateAll();
    },
    onError: (err) => toast.error(apiErrorMessage(err, "Failed to update entry")),
  });

  const deleteMutation = useMutation({
    mutationFn: (id: number) => deleteDailyConveyanceEntry(id),
    onSuccess: (res) => {
      toast.success(res.message || "Entry deleted");
      setDeleteTarget(null);
      invalidateAll();
    },
    onError: (err) => toast.error(apiErrorMessage(err, "Failed to delete entry")),
  });

  const submitMutation = useMutation({
    mutationFn: () => submitDailyConveyanceReport({ year, month }),
    onSuccess: (res) => {
      toast.success(res.message || "Monthly report submitted");
      invalidateAll();
    },
    onError: (err) => toast.error(apiErrorMessage(err, "Failed to submit report")),
  });

  const approveMutation = useMutation({
    mutationFn: (reportId: number) => approveDailyConveyanceReport(reportId),
    onSuccess: (res) => {
      toast.success(res.message || "Report approved");
      invalidateAll();
    },
    onError: (err) => toast.error(apiErrorMessage(err, "Failed to approve report")),
  });

  const rejectMutation = useMutation({
    mutationFn: ({ reportId, reason }: { reportId: number; reason: string }) =>
      rejectDailyConveyanceReport(reportId, reason),
    onSuccess: (res) => {
      toast.success(res.message || "Report rejected");
      setRejectOpen(false);
      setRejectReason("");
      invalidateAll();
    },
    onError: (err) => toast.error(apiErrorMessage(err, "Failed to reject report")),
  });

  const unlockMutation = useMutation({
    mutationFn: (reportId: number) => unlockDailyConveyanceReport(reportId),
    onSuccess: (res) => {
      toast.success(res.message || "Report unlocked");
      invalidateAll();
    },
    onError: (err) => toast.error(apiErrorMessage(err, "Failed to unlock report")),
  });

  const lockMutation = useMutation({
    mutationFn: (reportId: number) => lockDailyConveyanceReport(reportId),
    onSuccess: (res) => {
      toast.success(res.message || "Report locked");
      invalidateAll();
    },
    onError: (err) => toast.error(apiErrorMessage(err, "Failed to lock report")),
  });

  const changePeriod = (nextYear: number, nextMonth: number) => {
    if (isPeriodAtEarliest(nextYear, nextMonth) === false && nextYear < EARLIEST_YEAR) return;
    if (nextYear < EARLIEST_YEAR || (nextYear === EARLIEST_YEAR && nextMonth < EARLIEST_MONTH)) {
      return;
    }
    if (!confirmIfDirty(formDirty)) return;
    if (formDirty) {
      setEntryDialogOpen(false);
      setFormDirty(false);
      setEditingEntry(null);
    }
    setYear(nextYear);
    setMonth(nextMonth);
  };

  const goPrev = () => {
    if (isPeriodAtEarliest(year, month)) return;
    const next = shiftPeriod(year, month, -1);
    changePeriod(next.year, next.month);
  };

  const goNext = () => {
    const next = shiftPeriod(year, month, 1);
    changePeriod(next.year, next.month);
  };

  const openCreate = () => {
    setEditingEntry(null);
    setFormRows([emptyEntry(year, month)]);
    setFormDirty(false);
    setEntryDialogOpen(true);
  };

  const openEdit = (entry: DailyConveyanceEntry) => {
    setEditingEntry(entry);
    setFormRows([entryFromApi(entry)]);
    setFormDirty(false);
    setEntryDialogOpen(true);
  };

  const closeEntryDialog = () => {
    if (!confirmIfDirty(formDirty)) return;
    setEntryDialogOpen(false);
    setFormDirty(false);
    setEditingEntry(null);
  };

  const updateFormRow = (index: number, patch: Partial<ConveyanceEntryInput>) => {
    setFormRows((rows) => rows.map((row, i) => (i === index ? { ...row, ...patch } : row)));
    setFormDirty(true);
  };

  const saveEntries = () => {
    for (let i = 0; i < formRows.length; i++) {
      const error = validateEntry(formRows[i], i, year, month);
      if (error) {
        toast.error(error);
        return;
      }
    }

    if (editingEntry) {
      updateMutation.mutate({ id: editingEntry.id, payload: formRows[0] });
      return;
    }

    createMutation.mutate({
      user_id: selectedUserId ?? authUser?.id,
      entries: formRows,
    });
  };

  const handleDownloadPdf = async () => {
    try {
      const result = await downloadDailyConveyancePdf(periodParams);
      toast.success(`Downloaded ${result.filename}`);
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Failed to download PDF");
    }
  };

  const reportId = dashboard?.report?.id ?? null;
  const groups = entriesData?.groups ?? [];
  const monthlyTotal = entriesData?.monthly_total ?? dashboard?.monthly_total ?? 0;
  const isEmpty = !loadingEntries && groups.length === 0;
  const saving = createMutation.isPending || updateMutation.isPending;

  const yearOptions = useMemo(() => {
    const current = Math.max(new Date().getFullYear(), EARLIEST_YEAR);
    const years: number[] = [];
    for (let y = EARLIEST_YEAR; y <= current + 1; y++) years.push(y);
    return years;
  }, []);

  if (loadingDashboard && !dashboard) {
    return <div className="p-6 text-muted-foreground">Loading daily conveyance…</div>;
  }

  if (dashboardError && !dashboard) {
    return (
      <div className="flex flex-1 flex-col items-center justify-center gap-3 p-6">
        <p className="text-sm text-destructive">Could not load daily conveyance report.</p>
        <Button type="button" variant="outline" onClick={() => refetchDashboard()}>
          Retry
        </Button>
        <Button type="button" variant="ghost" asChild>
          <Link href="/reports">Back to reports</Link>
        </Button>
      </div>
    );
  }

  return (
    <div className="flex flex-1 flex-col gap-4 p-4 sm:gap-6 sm:p-6">
      <PageHeader
        title="Daily Conveyance Report"
        description={
          dashboard?.employee
            ? `${dashboard.employee.name}${
                dashboard.employee.employee_code ? ` · ${dashboard.employee.employee_code}` : ""
              }`
            : "Track monthly travel expenses"
        }
      >
        <Button
          variant="outline"
          onClick={() => {
            if (!confirmIfDirty(formDirty)) return;
            if (formDirty) {
              setEntryDialogOpen(false);
              setFormDirty(false);
            }
            router.push("/reports");
          }}
        >
          <ArrowLeft className="mr-2 h-4 w-4" />
          Back
        </Button>
      </PageHeader>

      <div className="flex flex-col gap-4 rounded-lg border bg-card p-4 sm:flex-row sm:items-center sm:justify-between">
        <div className="flex flex-wrap items-center gap-2">
          <Button
            type="button"
            variant="outline"
            size="icon"
            onClick={goPrev}
            disabled={isPeriodAtEarliest(year, month)}
            aria-label="Previous month"
          >
            <ChevronLeft className="h-4 w-4" />
          </Button>
          <Button
            type="button"
            variant="outline"
            className="min-w-[10rem] font-semibold tracking-wide"
            onClick={() => {
              setPickerYear(year);
              setPickerMonth(month);
              setMonthPickerOpen(true);
            }}
          >
            {dashboard?.month_label ?? `${MONTH_OPTIONS[month - 1]?.label.toUpperCase()}, ${String(year).slice(-2)}`}
          </Button>
          <Button type="button" variant="outline" size="icon" onClick={goNext} aria-label="Next month">
            <ChevronRight className="h-4 w-4" />
          </Button>
          {dashboard?.status && statusBadge(dashboard.status)}
        </div>

        <div className="text-right">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">Total Conveyance</p>
          <p className="text-xl font-semibold tabular-nums">{formatBdtLabel(monthlyTotal)}</p>
        </div>
      </div>

      {dashboard?.can_view_all && (
        <div className="flex flex-col gap-2 sm:max-w-md">
          <Label>Employee</Label>
          <SearchInput
            value={employeeSearch}
            onChange={setEmployeeSearch}
            placeholder="Search employees…"
          />
          <Select
            value={String(selectedUserId ?? dashboard.employee.id)}
            onValueChange={(value) => {
              if (!confirmIfDirty(formDirty)) return;
              if (formDirty) {
                setEntryDialogOpen(false);
                setFormDirty(false);
                setEditingEntry(null);
              }
              setSelectedUserId(Number(value));
            }}
          >
            <SelectTrigger>
              <SelectValue placeholder="Select employee" />
            </SelectTrigger>
            <SelectContent>
              {(employees.length > 0
                ? employees
                : [dashboard.employee]
              ).map((emp) => (
                <SelectItem key={emp.id} value={String(emp.id)}>
                  {emp.name}
                  {emp.employee_code ? ` (${emp.employee_code})` : ""}
                  {emp.designation
                    ? ` · ${emp.designation}`
                    : emp.roles?.length
                      ? ` · ${emp.roles[0]}`
                      : ""}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      )}

      {dashboard?.status === "rejected" && dashboard.rejection_reason && (
        <div className="rounded-md border border-destructive/30 bg-destructive/5 px-3 py-2 text-sm text-destructive">
          Rejection reason: {dashboard.rejection_reason}
        </div>
      )}

      <div className="flex flex-wrap gap-2">
        {canCreate && dashboard?.can_edit && (
          <Button type="button" onClick={openCreate}>
            <Plus className="mr-2 h-4 w-4" />
            Create Entry
          </Button>
        )}
        {dashboard?.can_submit && (
          <Button
            type="button"
            variant="secondary"
            disabled={submitMutation.isPending}
            onClick={() => {
              if (
                window.confirm(
                  `Submit this conveyance report for ${dashboard?.month_label ?? "the selected month"}? You will not be able to edit the entries after submission unless the report is rejected or reopened.`
                )
              ) {
                submitMutation.mutate();
              }
            }}
          >
            {submitMutation.isPending ? "Submitting…" : "Submit Monthly Report"}
          </Button>
        )}
        {canExport && dashboard?.can_download && (
          <Button type="button" variant="outline" onClick={handleDownloadPdf}>
            <Download className="mr-2 h-4 w-4" />
            Download PDF
          </Button>
        )}
        {canApprove && dashboard?.can_approve && reportId && (
          <Button
            type="button"
            className="bg-emerald-600 hover:bg-emerald-500"
            disabled={approveMutation.isPending}
            onClick={() => {
              if (window.confirm("Approve this monthly conveyance report?")) {
                approveMutation.mutate(reportId);
              }
            }}
          >
            {approveMutation.isPending ? "Approving…" : "Approve"}
          </Button>
        )}
        {canReject && dashboard?.can_reject && reportId && (
          <Button type="button" variant="destructive" onClick={() => setRejectOpen(true)}>
            Reject
          </Button>
        )}
        {dashboard?.can_lock && reportId && (
          <Button
            type="button"
            variant="outline"
            disabled={lockMutation.isPending}
            onClick={() => {
              if (window.confirm("Lock this approved report to prevent further changes?")) {
                lockMutation.mutate(reportId);
              }
            }}
          >
            {lockMutation.isPending ? "Locking…" : "Lock"}
          </Button>
        )}
        {dashboard?.can_unlock && reportId && (
          <Button
            type="button"
            variant="outline"
            disabled={unlockMutation.isPending}
            onClick={() => {
              if (window.confirm("Unlock this report and return it to draft?")) {
                unlockMutation.mutate(reportId);
              }
            }}
          >
            <LockOpen className="mr-2 h-4 w-4" />
            {unlockMutation.isPending ? "Unlocking…" : "Unlock"}
          </Button>
        )}
      </div>

      {loadingEntries ? (
        <p className="text-sm text-muted-foreground">Loading entries…</p>
      ) : entriesError ? (
        <div className="flex flex-col items-start gap-2">
          <p className="text-sm text-destructive">Could not load entries.</p>
          <Button type="button" variant="outline" size="sm" onClick={() => refetchEntries()}>
            Retry
          </Button>
        </div>
      ) : isEmpty ? (
        <div className="flex flex-col items-center justify-center gap-3 rounded-lg border border-dashed py-16 text-center">
          <p className="text-sm text-muted-foreground">No conveyance entries found for this month.</p>
          {canCreate && dashboard?.can_edit && (
            <Button type="button" onClick={openCreate}>
              <Plus className="mr-2 h-4 w-4" />
              Create Entry
            </Button>
          )}
        </div>
      ) : (
        <div className="overflow-x-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead className="w-14">S/N</TableHead>
                <TableHead>Date</TableHead>
                <TableHead>From</TableHead>
                <TableHead>Departure</TableHead>
                <TableHead>To</TableHead>
                <TableHead>Arrival</TableHead>
                <TableHead>Means</TableHead>
                <TableHead className="text-right">Amount (BDT)</TableHead>
                <TableHead>Remarks</TableHead>
                <TableHead className="w-24 text-right">Actions</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {groups.map((group) => (
                <Fragment key={group.date}>
                  {group.entries.map((entry) => (
                    <TableRow key={entry.id}>
                      <TableCell className="tabular-nums text-muted-foreground">{entry.serial}</TableCell>
                      <TableCell className="whitespace-nowrap">{entry.date_label}</TableCell>
                      <TableCell>{entry.started_from}</TableCell>
                      <TableCell className="whitespace-nowrap">{entry.departure_time_label}</TableCell>
                      <TableCell>{entry.destination}</TableCell>
                      <TableCell className="whitespace-nowrap">{entry.arrival_time_label}</TableCell>
                      <TableCell>{entry.means_label}</TableCell>
                      <TableCell className="text-right tabular-nums">{formatBdtLabel(entry.amount)}</TableCell>
                      <TableCell className="max-w-[12rem] truncate text-muted-foreground">
                        {entry.remarks || "—"}
                      </TableCell>
                      <TableCell className="text-right">
                        <div className="flex justify-end gap-1">
                          {canUpdate && dashboard?.can_edit && (
                            <Button
                              type="button"
                              variant="ghost"
                              size="icon"
                              onClick={() => openEdit(entry)}
                              aria-label="Edit entry"
                            >
                              <Pencil className="h-4 w-4" />
                            </Button>
                          )}
                          {canDelete && dashboard?.can_edit && (
                            <Button
                              type="button"
                              variant="ghost"
                              size="icon"
                              onClick={() => setDeleteTarget(entry)}
                              aria-label="Delete entry"
                            >
                              <Trash2 className="h-4 w-4 text-destructive" />
                            </Button>
                          )}
                        </div>
                      </TableCell>
                    </TableRow>
                  ))}
                  <TableRow className="bg-muted/40 hover:bg-muted/40">
                    <TableCell colSpan={7} className="text-right text-xs font-medium uppercase tracking-wide text-muted-foreground">
                      Daily total · {group.date_label}
                    </TableCell>
                    <TableCell className="text-right text-sm font-semibold tabular-nums">
                      {formatBdtLabel(group.daily_total)}
                    </TableCell>
                    <TableCell colSpan={2} />
                  </TableRow>
                </Fragment>
              ))}
            </TableBody>
            <TableFooter>
              <TableRow>
                <TableCell colSpan={7} className="text-right font-semibold">
                  Monthly total
                </TableCell>
                <TableCell className="text-right font-semibold tabular-nums">
                  {formatBdtLabel(monthlyTotal)}
                </TableCell>
                <TableCell colSpan={2} />
              </TableRow>
            </TableFooter>
          </Table>
        </div>
      )}

      {/* Month picker */}
      <Dialog open={monthPickerOpen} onOpenChange={setMonthPickerOpen}>
        <DialogContent className="sm:max-w-sm">
          <DialogHeader>
            <DialogTitle>Select month</DialogTitle>
            <DialogDescription>Choose year and month for the conveyance report.</DialogDescription>
          </DialogHeader>
          <div className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-2">
              <Label>Year</Label>
              <Select value={String(pickerYear)} onValueChange={(v) => setPickerYear(Number(v))}>
                <SelectTrigger>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {yearOptions.map((y) => (
                    <SelectItem key={y} value={String(y)}>
                      {y}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className="space-y-2">
              <Label>Month</Label>
              <Select value={String(pickerMonth)} onValueChange={(v) => setPickerMonth(Number(v))}>
                <SelectTrigger>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {MONTH_OPTIONS.filter(
                    (m) => pickerYear > EARLIEST_YEAR || m.value >= EARLIEST_MONTH
                  ).map((m) => (
                    <SelectItem key={m.value} value={String(m.value)}>
                      {m.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setMonthPickerOpen(false)}>
              Cancel
            </Button>
            <Button
              type="button"
              onClick={() => {
                changePeriod(pickerYear, pickerMonth);
                setMonthPickerOpen(false);
              }}
            >
              Apply
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Create / Edit */}
      <Dialog
        open={entryDialogOpen}
        onOpenChange={(open) => {
          if (!open) closeEntryDialog();
          else setEntryDialogOpen(true);
        }}
      >
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
          <DialogHeader>
            <DialogTitle>{editingEntry ? "Edit conveyance entry" : "Create conveyance entries"}</DialogTitle>
            <DialogDescription>
              Reporting month: {MONTH_OPTIONS[month - 1]?.label} {year}. Times use 12-hour AM/PM display in
              reports; values are stored as H:i.
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-6">
            {formRows.map((row, index) => {
              const crossesMidnight =
                Boolean(row.departure_time) &&
                Boolean(row.arrival_time) &&
                row.arrival_time < row.departure_time;
              return (
              <div key={index} className="space-y-3 rounded-lg border p-3">
                {!editingEntry && formRows.length > 1 && (
                  <div className="flex items-center justify-between">
                    <p className="text-sm font-medium">Entry {index + 1}</p>
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      onClick={() => {
                        setFormRows((rows) => (rows.length <= 1 ? rows : rows.filter((_, i) => i !== index)));
                        setFormDirty(true);
                      }}
                      disabled={formRows.length <= 1}
                    >
                      Remove
                    </Button>
                  </div>
                )}
                <div className="grid gap-3 sm:grid-cols-2">
                  <div className="space-y-2">
                    <Label>Date</Label>
                    <Input
                      type="date"
                      value={row.conveyance_date}
                      min={`${year}-${String(month).padStart(2, "0")}-01`}
                      max={`${year}-${String(month).padStart(2, "0")}-${String(
                        new Date(year, month, 0).getDate()
                      ).padStart(2, "0")}`}
                      onChange={(e) => updateFormRow(index, { conveyance_date: e.target.value })}
                    />
                  </div>
                  <div className="space-y-2">
                    <Label>Amount (BDT)</Label>
                    <Input
                      type="number"
                      min={0}
                      step="0.01"
                      value={row.amount || ""}
                      onChange={(e) =>
                        updateFormRow(index, { amount: e.target.value === "" ? 0 : Number(e.target.value) })
                      }
                    />
                  </div>
                  <div className="space-y-2">
                    <Label>Started From</Label>
                    <Input
                      value={row.started_from}
                      onChange={(e) => updateFormRow(index, { started_from: e.target.value })}
                    />
                  </div>
                  <div className="space-y-2">
                    <Label>Departure Time</Label>
                    <Input
                      type="time"
                      value={row.departure_time}
                      onChange={(e) => updateFormRow(index, { departure_time: e.target.value })}
                    />
                  </div>
                  <div className="space-y-2">
                    <Label>Destination</Label>
                    <Input
                      value={row.destination}
                      onChange={(e) => updateFormRow(index, { destination: e.target.value })}
                    />
                  </div>
                  <div className="space-y-2">
                    <Label>Arrival Time</Label>
                    <Input
                      type="time"
                      value={row.arrival_time}
                      onChange={(e) => updateFormRow(index, { arrival_time: e.target.value })}
                    />
                    {crossesMidnight && (
                      <p className="text-xs text-amber-700">
                        Arrival is earlier than departure (allowed for overnight trips).
                      </p>
                    )}
                  </div>
                  <div className="space-y-2">
                    <Label>Transport Means</Label>
                    <Select
                      value={row.transport_means}
                      onValueChange={(value) =>
                        updateFormRow(index, { transport_means: value as TransportMeans })
                      }
                    >
                      <SelectTrigger>
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        {TRANSPORT_OPTIONS.map((opt) => (
                          <SelectItem key={opt.value} value={opt.value}>
                            {opt.label}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                  {row.transport_means === "other" && (
                    <div className="space-y-2">
                      <Label>Other Transport Means</Label>
                      <Input
                        value={row.other_transport_means ?? ""}
                        onChange={(e) =>
                          updateFormRow(index, { other_transport_means: e.target.value })
                        }
                      />
                    </div>
                  )}
                  <div className="space-y-2 sm:col-span-2">
                    <Label>Remarks</Label>
                    <Textarea
                      value={row.remarks ?? ""}
                      onChange={(e) => updateFormRow(index, { remarks: e.target.value })}
                      rows={2}
                    />
                  </div>
                </div>
              </div>
              );
            })}
          </div>

          {!editingEntry && (
            <Button
              type="button"
              variant="outline"
              onClick={() => {
                setFormRows((rows) => {
                  const last = rows[rows.length - 1];
                  const next = emptyEntry(year, month);
                  if (last?.conveyance_date) {
                    next.conveyance_date = last.conveyance_date;
                  }
                  return [...rows, next];
                });
                setFormDirty(true);
              }}
            >
              <Plus className="mr-2 h-4 w-4" />
              Add Another Entry
            </Button>
          )}

          <DialogFooter>
            <Button type="button" variant="outline" onClick={closeEntryDialog} disabled={saving}>
              Back
            </Button>
            <Button type="button" onClick={saveEntries} disabled={saving}>
              {saving ? "Saving…" : editingEntry ? "Update Entry" : "Save"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Delete confirm */}
      <Dialog open={Boolean(deleteTarget)} onOpenChange={(open) => !open && setDeleteTarget(null)}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>Delete entry</DialogTitle>
            <DialogDescription>
              Delete conveyance from {deleteTarget?.started_from} to {deleteTarget?.destination} on{" "}
              {deleteTarget?.date_label}? This cannot be undone.
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setDeleteTarget(null)}>
              Cancel
            </Button>
            <Button
              type="button"
              variant="destructive"
              disabled={deleteMutation.isPending}
              onClick={() => deleteTarget && deleteMutation.mutate(deleteTarget.id)}
            >
              {deleteMutation.isPending ? "Deleting…" : "Delete"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Reject dialog */}
      <Dialog
        open={rejectOpen}
        onOpenChange={(open) => {
          setRejectOpen(open);
          if (!open) setRejectReason("");
        }}
      >
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>Reject monthly report</DialogTitle>
            <DialogDescription>Provide a reason for rejection. The employee will see this note.</DialogDescription>
          </DialogHeader>
          <div className="space-y-2">
            <Label>Reason</Label>
            <Textarea
              value={rejectReason}
              onChange={(e) => setRejectReason(e.target.value)}
              rows={4}
              placeholder="Explain why this report is rejected…"
            />
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setRejectOpen(false)}>
              Cancel
            </Button>
            <Button
              type="button"
              variant="destructive"
              disabled={rejectMutation.isPending || !rejectReason.trim()}
              onClick={() => {
                if (!reportId) return;
                if (!rejectReason.trim()) {
                  toast.error("Rejection reason is required");
                  return;
                }
                rejectMutation.mutate({ reportId, reason: rejectReason.trim() });
              }}
            >
              {rejectMutation.isPending ? "Rejecting…" : "Reject Report"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
