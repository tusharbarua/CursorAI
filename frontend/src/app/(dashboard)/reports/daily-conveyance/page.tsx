"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  ArrowLeft,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  ChevronUp,
  Download,
  Info,
  LockOpen,
  Pencil,
  Plus,
  Trash2,
} from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { Fragment, useCallback, useEffect, useMemo, useState, type ReactNode } from "react";
import { toast } from "sonner";
import { PageHeader } from "@/components/shared/page-header";
import { conveyanceLoadErrorMessage } from "@/lib/daily-conveyance-errors";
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
  fetchEmployeeMonthlySummaries,
  previewDayTotals,
  rejectDailyConveyanceReport,
  submitDailyConveyanceReport,
  unlockDailyConveyanceReport,
  lockDailyConveyanceReport,
  updateDailyConveyanceEntry,
  type ConveyanceEntryInput,
  type ConveyanceStatus,
  type DailyConveyanceEntry,
  type DailyConveyanceGroup,
  type DaySummaryInput,
  type NetLabel,
  type TransportMeans,
} from "@/lib/daily-conveyance-api";
import {
  ZERO_COST_REASON_OPTIONS,
  parseZeroCostRemarks,
} from "@/lib/daily-conveyance-zero-cost";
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

const DEFAULT_INDEPENDENCE_NOTE =
  "This report is calculated independently for the selected month. No prior-month balance is carried forward.";

const TOOLTIPS = {
  gross:
    "Gross Cost = Total Conveyance + Food + Miscellaneous for the period. It is the full expense before advance.",
  advance:
    "Advance Received is money given to the employee for that day’s expenses. Report-only — it does not post to Accounting.",
  due: "Due to Employee = Gross Cost − Advance when Gross exceeds Advance. Amount still owed to the employee.",
  excess:
    "Excess Advance = Advance − Gross when Advance exceeds Gross. Amount already paid beyond expenses (not an accounting receivable).",
};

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
    amount: "",
    remarks: "",
    zero_cost_reason: "",
    zero_cost_other: "",
  };
}

function emptyDaySummary(date: string): DaySummaryInput {
  return {
    conveyance_date: date,
    food_cost: 0,
    miscellaneous_cost: 0,
    miscellaneous_description: "",
    advance_received: 0,
    advance_reference: "",
    remarks: "",
  };
}

function daySummaryFromGroup(group: DailyConveyanceGroup): DaySummaryInput {
  return {
    conveyance_date: group.date,
    food_cost: group.daily_food_cost ?? 0,
    miscellaneous_cost: group.daily_miscellaneous_cost ?? 0,
    miscellaneous_description: group.miscellaneous_description ?? "",
    advance_received: group.daily_advance_received ?? 0,
    advance_reference: group.advance_reference ?? "",
    remarks: group.day_remarks ?? "",
  };
}

function toTimeInput(value?: string | null): string {
  if (!value) return "";
  return value.length >= 5 ? value.slice(0, 5) : value;
}

function entryFromApi(row: DailyConveyanceEntry): ConveyanceEntryInput {
  const zeroCost =
    Number(row.amount) === 0 ? parseZeroCostRemarks(row.remarks) : { reason: "", other: "" };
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
    zero_cost_reason: zeroCost.reason,
    zero_cost_other: zeroCost.other,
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

function validateMoneyField(value: number, label: string, prefix: string): string | null {
  if (!Number.isFinite(Number(value)) || Number(value) < 0) {
    return `${prefix} ${label} must be zero or greater`;
  }
  if (!/^\d+(\.\d{1,2})?$/.test(String(value))) {
    return `${prefix} ${label} may have at most two decimal places`;
  }
  if (Number(value) > 9999999.99) {
    return `${prefix} ${label} exceeds the maximum allowed`;
  }
  return null;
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
  if (row.amount === "" || row.amount === null || row.amount === undefined) {
    return `${prefix} Amount is required`;
  }
  if (!Number.isFinite(Number(row.amount)) || Number(row.amount) < 0) {
    return `${prefix} Amount must be zero or greater`;
  }
  if (!/^\d+(\.\d{1,2})?$/.test(String(row.amount))) {
    return `${prefix} Amount may have at most two decimal places`;
  }
  if (Number(row.amount) > 9999999.99) {
    return `${prefix} Amount exceeds the maximum allowed`;
  }
  if (Number(row.amount) === 0) {
    const reason = row.zero_cost_reason?.trim() ?? "";
    const remarks = row.remarks?.trim() ?? "";
    if (!reason && !remarks) {
      return `${prefix} Zero-cost reason is required when amount is 0.00`;
    }
    if (reason === "other" && !(row.zero_cost_other?.trim() || remarks)) {
      return `${prefix} Please describe the zero-cost reason (Other)`;
    }
  }
  return null;
}

function validateDaySummary(row: DaySummaryInput, index: number): string | null {
  const prefix = `Day summary (${row.conveyance_date || `#${index + 1}`}):`;
  if (!row.conveyance_date) return `${prefix} date is required`;

  const foodErr = validateMoneyField(Number(row.food_cost) || 0, "Food cost", prefix);
  if (foodErr) return foodErr;
  const miscErr = validateMoneyField(Number(row.miscellaneous_cost) || 0, "Miscellaneous cost", prefix);
  if (miscErr) return miscErr;
  const advErr = validateMoneyField(Number(row.advance_received) || 0, "Advance received", prefix);
  if (advErr) return advErr;

  if (Number(row.miscellaneous_cost) > 0 && !row.miscellaneous_description?.trim()) {
    return `${prefix} Miscellaneous description is required when misc cost is greater than zero`;
  }
  if (Number(row.advance_received) > 0 && !row.advance_reference?.trim()) {
    return `${prefix} Advance reference is required when advance is greater than zero`;
  }
  return null;
}

function syncDaySummaries(
  rows: ConveyanceEntryInput[],
  previous: DaySummaryInput[],
  groups?: DailyConveyanceGroup[]
): DaySummaryInput[] {
  const dates = Array.from(
    new Set(rows.map((r) => r.conveyance_date).filter(Boolean))
  ).sort();
  const prevByDate = new Map(previous.map((s) => [s.conveyance_date, s]));
  const groupByDate = new Map((groups ?? []).map((g) => [g.date, g]));

  return dates.map((date) => {
    const existing = prevByDate.get(date);
    if (existing) return { ...existing, conveyance_date: date };
    const group = groupByDate.get(date);
    if (group) return daySummaryFromGroup(group);
    return emptyDaySummary(date);
  });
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

function netLabelText(label: NetLabel | string | undefined, netPosition: number): string {
  if (label === "due_to_employee" || (!label && netPosition > 0)) {
    return "Due to Employee";
  }
  if (label === "excess_advance" || (!label && netPosition < 0)) {
    return "Excess Advance";
  }
  return "Balance";
}

function netDisplayAmount(label: NetLabel | string | undefined, netPosition: number): number {
  if (label === "excess_advance" || (!label && netPosition < 0)) {
    return Math.abs(netPosition);
  }
  if (label === "due_to_employee" || (!label && netPosition > 0)) {
    return netPosition;
  }
  return 0;
}

function TipLabel({ children, tip }: { children: ReactNode; tip: string }) {
  return (
    <span className="inline-flex items-center gap-1" title={tip}>
      {children}
      <Info className="h-3.5 w-3.5 shrink-0 text-muted-foreground" aria-hidden />
      <span className="sr-only">{tip}</span>
    </span>
  );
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
  const [daySummaries, setDaySummaries] = useState<DaySummaryInput[]>([]);
  const [formDirty, setFormDirty] = useState(false);

  const [deleteTarget, setDeleteTarget] = useState<DailyConveyanceEntry | null>(null);
  const [rejectOpen, setRejectOpen] = useState(false);
  const [rejectReason, setRejectReason] = useState("");

  const [summaryOpen, setSummaryOpen] = useState(true);
  const [summaryStatus, setSummaryStatus] = useState<string>("all");
  const [summaryDueFilter, setSummaryDueFilter] = useState<string>("all");
  const [summarySearch, setSummarySearch] = useState("");
  const [debouncedSummarySearch, setDebouncedSummarySearch] = useState("");
  const [viewMode, setViewMode] = useState<"detail" | "summary">("detail");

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
    const t = window.setTimeout(() => setDebouncedSummarySearch(summarySearch), 300);
    return () => window.clearTimeout(t);
  }, [summarySearch]);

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
    error: dashboardQueryError,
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

  const {
    data: employeeSummaries,
    isLoading: loadingSummaries,
    isError: summariesError,
    refetch: refetchSummaries,
  } = useQuery({
    queryKey: [
      "daily-conveyance-employee-summaries",
      year,
      month,
      summaryStatus,
      summaryDueFilter,
      debouncedSummarySearch,
    ],
    queryFn: () =>
      fetchEmployeeMonthlySummaries({
        year,
        month,
        status: summaryStatus === "all" ? undefined : summaryStatus,
        due_filter: summaryDueFilter === "all" ? undefined : summaryDueFilter,
        search: debouncedSummarySearch || undefined,
      }),
    enabled: Boolean(dashboard?.can_view_all),
  });

  const invalidateAll = useCallback(() => {
    queryClient.invalidateQueries({ queryKey: ["daily-conveyance-dashboard"] });
    queryClient.invalidateQueries({ queryKey: ["daily-conveyance-entries"] });
    queryClient.invalidateQueries({ queryKey: ["daily-conveyance-employee-summaries"] });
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
    mutationFn: ({
      id,
      payload,
    }: {
      id: number;
      payload: ConveyanceEntryInput & { day_summary?: DaySummaryInput | null };
    }) => updateDailyConveyanceEntry(id, payload),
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
    const first = emptyEntry(year, month);
    setEditingEntry(null);
    setFormRows([first]);
    setDaySummaries([emptyDaySummary(first.conveyance_date)]);
    setFormDirty(false);
    setEntryDialogOpen(true);
  };

  const openEdit = (entry: DailyConveyanceEntry) => {
    const group = (entriesData?.groups ?? []).find((g) => g.date === entry.conveyance_date);
    setEditingEntry(entry);
    setFormRows([entryFromApi(entry)]);
    setDaySummaries([
      group ? daySummaryFromGroup(group) : emptyDaySummary(entry.conveyance_date),
    ]);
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
    setFormRows((rows) => {
      const next = rows.map((row, i) => (i === index ? { ...row, ...patch } : row));
      if ("conveyance_date" in patch) {
        setDaySummaries((prev) => syncDaySummaries(next, prev, entriesData?.groups));
      }
      return next;
    });
    setFormDirty(true);
  };

  const updateDaySummary = (date: string, patch: Partial<DaySummaryInput>) => {
    setDaySummaries((rows) =>
      rows.map((row) => (row.conveyance_date === date ? { ...row, ...patch } : row))
    );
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

    const synced = syncDaySummaries(formRows, daySummaries, entriesData?.groups);
    for (let i = 0; i < synced.length; i++) {
      const error = validateDaySummary(synced[i], i);
      if (error) {
        toast.error(error);
        return;
      }
    }

    if (editingEntry) {
      updateMutation.mutate({
        id: editingEntry.id,
        payload: {
          ...formRows[0],
          day_summary: synced[0] ?? null,
        },
      });
      return;
    }

    createMutation.mutate({
      user_id: selectedUserId ?? authUser?.id,
      entries: formRows,
      day_summaries: synced,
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

  const selectEmployeeFromSummary = (userId: number) => {
    if (!confirmIfDirty(formDirty)) return;
    if (formDirty) {
      setEntryDialogOpen(false);
      setFormDirty(false);
      setEditingEntry(null);
    }
    setSelectedUserId(userId);
    setViewMode("detail");
    setSummaryOpen(false);
  };

  const reportId = dashboard?.report?.id ?? null;
  const groups = entriesData?.groups ?? [];
  const monthlyConveyance =
    entriesData?.monthly_conveyance_total ??
    dashboard?.monthly_conveyance_total ??
    entriesData?.monthly_total ??
    dashboard?.monthly_total ??
    0;
  const monthlyFood = entriesData?.monthly_food_total ?? dashboard?.monthly_food_total ?? 0;
  const monthlyMisc =
    entriesData?.monthly_miscellaneous_total ?? dashboard?.monthly_miscellaneous_total ?? 0;
  const monthlyGross = entriesData?.monthly_gross_total ?? dashboard?.monthly_gross_total ?? 0;
  const monthlyAdvance =
    entriesData?.monthly_advance_total ?? dashboard?.monthly_advance_total ?? 0;
  const monthlyNet =
    entriesData?.monthly_net_position ?? dashboard?.monthly_net_position ?? 0;
  const monthlyNetLabel =
    entriesData?.monthly_net_label ?? dashboard?.monthly_net_label ?? "balanced";
  const independenceNote =
    entriesData?.independence_note ??
    dashboard?.independence_note ??
    employeeSummaries?.independence_note ??
    DEFAULT_INDEPENDENCE_NOTE;
  const isEmpty = !loadingEntries && groups.length === 0;
  const saving = createMutation.isPending || updateMutation.isPending;

  const yearOptions = useMemo(() => {
    const current = Math.max(new Date().getFullYear(), EARLIEST_YEAR);
    const years: number[] = [];
    for (let y = EARLIEST_YEAR; y <= current + 1; y++) years.push(y);
    return years;
  }, []);

  const formDayPreviews = useMemo(() => {
    return daySummaries.map((summary) => {
      const tripSum = formRows
        .filter((r) => r.conveyance_date === summary.conveyance_date)
        .reduce((acc, r) => acc + (Number(r.amount) || 0), 0);
      return {
        date: summary.conveyance_date,
        preview: previewDayTotals(
          tripSum,
          Number(summary.food_cost) || 0,
          Number(summary.miscellaneous_cost) || 0,
          Number(summary.advance_received) || 0
        ),
      };
    });
  }, [daySummaries, formRows]);

  if (loadingDashboard && !dashboard) {
    return <div className="p-6 text-muted-foreground">Loading daily conveyance…</div>;
  }

  if (dashboardError && !dashboard) {
    return (
      <div className="flex flex-1 flex-col items-center justify-center gap-3 p-6">
        <p className="text-sm text-destructive">{conveyanceLoadErrorMessage(dashboardQueryError)}</p>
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
      </div>

      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
        <div className="rounded-lg border bg-card p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">Total Conveyance</p>
          <p className="mt-1 text-lg font-semibold tabular-nums">{formatBdtLabel(monthlyConveyance)}</p>
        </div>
        <div className="rounded-lg border bg-card p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">Total Food</p>
          <p className="mt-1 text-lg font-semibold tabular-nums">{formatBdtLabel(monthlyFood)}</p>
        </div>
        <div className="rounded-lg border bg-card p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">Total Misc</p>
          <p className="mt-1 text-lg font-semibold tabular-nums">{formatBdtLabel(monthlyMisc)}</p>
        </div>
        <div className="rounded-lg border bg-card p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">
            <TipLabel tip={TOOLTIPS.gross}>Gross</TipLabel>
          </p>
          <p className="mt-1 text-lg font-semibold tabular-nums">{formatBdtLabel(monthlyGross)}</p>
        </div>
        <div className="rounded-lg border bg-card p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">
            <TipLabel tip={TOOLTIPS.advance}>Advance Received</TipLabel>
          </p>
          <p className="mt-1 text-lg font-semibold tabular-nums">{formatBdtLabel(monthlyAdvance)}</p>
        </div>
        <div className="rounded-lg border bg-card p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">
            <TipLabel
              tip={
                monthlyNetLabel === "excess_advance" || monthlyNet < 0
                  ? TOOLTIPS.excess
                  : TOOLTIPS.due
              }
            >
              {netLabelText(monthlyNetLabel, monthlyNet)}
            </TipLabel>
          </p>
          <p className="mt-1 text-lg font-semibold tabular-nums">
            {formatBdtLabel(netDisplayAmount(monthlyNetLabel, monthlyNet))}
          </p>
        </div>
      </div>

      <p className="text-xs text-muted-foreground">{independenceNote}</p>

      {dashboard?.can_view_all && (
        <div className="rounded-lg border bg-card">
          <button
            type="button"
            className="flex w-full items-center justify-between gap-2 px-4 py-3 text-left"
            onClick={() => {
              setSummaryOpen((open) => !open);
              if (!summaryOpen) setViewMode("summary");
            }}
          >
            <div>
              <p className="text-sm font-semibold">Employee Monthly Summary</p>
              <p className="text-xs text-muted-foreground">
                Filter by status and due position, then open an employee detail view.
              </p>
            </div>
            {summaryOpen ? (
              <ChevronUp className="h-4 w-4 text-muted-foreground" />
            ) : (
              <ChevronDown className="h-4 w-4 text-muted-foreground" />
            )}
          </button>

          {summaryOpen && (
            <div className="space-y-3 border-t p-4">
              <div className="flex flex-wrap gap-2">
                <Button
                  type="button"
                  size="sm"
                  variant={viewMode === "summary" ? "default" : "outline"}
                  onClick={() => setViewMode("summary")}
                >
                  Summary table
                </Button>
                <Button
                  type="button"
                  size="sm"
                  variant={viewMode === "detail" ? "default" : "outline"}
                  onClick={() => setViewMode("detail")}
                >
                  Employee detail
                </Button>
              </div>

              <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div className="space-y-2">
                  <Label>Status</Label>
                  <Select value={summaryStatus} onValueChange={setSummaryStatus}>
                    <SelectTrigger>
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="all">All statuses</SelectItem>
                      <SelectItem value="draft">Draft</SelectItem>
                      <SelectItem value="submitted">Submitted</SelectItem>
                      <SelectItem value="approved">Approved</SelectItem>
                      <SelectItem value="rejected">Rejected</SelectItem>
                      <SelectItem value="locked">Locked</SelectItem>
                    </SelectContent>
                  </Select>
                </div>
                <div className="space-y-2">
                  <Label>Due filter</Label>
                  <Select value={summaryDueFilter} onValueChange={setSummaryDueFilter}>
                    <SelectTrigger>
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="all">All</SelectItem>
                      <SelectItem value="due">Due to employee</SelectItem>
                      <SelectItem value="excess">Excess advance</SelectItem>
                      <SelectItem value="settled">Settled (balance)</SelectItem>
                    </SelectContent>
                  </Select>
                </div>
                <div className="space-y-2 sm:col-span-2">
                  <Label>Search</Label>
                  <SearchInput
                    value={summarySearch}
                    onChange={setSummarySearch}
                    placeholder="Search employees…"
                  />
                </div>
              </div>

              {viewMode === "summary" && (
                <>
                  {loadingSummaries ? (
                    <p className="text-sm text-muted-foreground">Loading employee summaries…</p>
                  ) : summariesError ? (
                    <div className="flex flex-col items-start gap-2">
                      <p className="text-sm text-destructive">Could not load employee summaries.</p>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => refetchSummaries()}
                      >
                        Retry
                      </Button>
                    </div>
                  ) : (employeeSummaries?.rows?.length ?? 0) === 0 ? (
                    <p className="py-6 text-center text-sm text-muted-foreground">
                      No employee summaries for this month.
                    </p>
                  ) : (
                    <div className="overflow-x-auto rounded-md border">
                      <Table>
                        <TableHeader>
                          <TableRow>
                            <TableHead>Employee</TableHead>
                            <TableHead>Code</TableHead>
                            <TableHead>Role / Designation</TableHead>
                            <TableHead className="text-right">Conveyance</TableHead>
                            <TableHead className="text-right">Food</TableHead>
                            <TableHead className="text-right">Misc</TableHead>
                            <TableHead className="text-right" title={TOOLTIPS.gross}>
                              Gross
                            </TableHead>
                            <TableHead className="text-right" title={TOOLTIPS.advance}>
                              Advance
                            </TableHead>
                            <TableHead className="text-right" title={TOOLTIPS.due}>
                              Due
                            </TableHead>
                            <TableHead className="text-right" title={TOOLTIPS.excess}>
                              Excess
                            </TableHead>
                            <TableHead>Status</TableHead>
                          </TableRow>
                        </TableHeader>
                        <TableBody>
                          {employeeSummaries?.rows.map((row) => (
                            <TableRow
                              key={row.user_id}
                              className="cursor-pointer"
                              onClick={() => selectEmployeeFromSummary(row.user_id)}
                            >
                              <TableCell className="font-medium">{row.name}</TableCell>
                              <TableCell>{row.employee_code || "—"}</TableCell>
                              <TableCell className="max-w-[10rem] truncate">
                                {row.designation || row.roles?.[0] || "—"}
                              </TableCell>
                              <TableCell className="text-right tabular-nums">
                                {formatBdtLabel(row.conveyance_total)}
                              </TableCell>
                              <TableCell className="text-right tabular-nums">
                                {formatBdtLabel(row.food_total)}
                              </TableCell>
                              <TableCell className="text-right tabular-nums">
                                {formatBdtLabel(row.miscellaneous_total)}
                              </TableCell>
                              <TableCell className="text-right tabular-nums">
                                {formatBdtLabel(row.gross_total)}
                              </TableCell>
                              <TableCell className="text-right tabular-nums">
                                {formatBdtLabel(row.advance_total)}
                              </TableCell>
                              <TableCell className="text-right tabular-nums">
                                {formatBdtLabel(row.due_to_employee)}
                              </TableCell>
                              <TableCell className="text-right tabular-nums">
                                {formatBdtLabel(row.excess_advance)}
                              </TableCell>
                              <TableCell>{statusBadge(row.status)}</TableCell>
                            </TableRow>
                          ))}
                        </TableBody>
                      </Table>
                    </div>
                  )}
                </>
              )}
            </div>
          )}
        </div>
      )}

      {(viewMode === "detail" || !dashboard?.can_view_all) && (
        <>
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
                  {(employees.length > 0 ? employees : [dashboard.employee]).map((emp) => (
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
              <p className="text-sm text-muted-foreground">
                No conveyance entries found for this month.
              </p>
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
                    <TableHead className="text-right">Conveyance Cost</TableHead>
                    <TableHead>Remarks</TableHead>
                    <TableHead className="w-24 text-right">Actions</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {groups.map((group) => {
                    const conveyanceTotal =
                      group.daily_conveyance_total ?? group.daily_total ?? 0;
                    const food = group.daily_food_cost ?? 0;
                    const misc = group.daily_miscellaneous_cost ?? 0;
                    const gross = group.daily_gross_cost ?? conveyanceTotal + food + misc;
                    const advance = group.daily_advance_received ?? 0;
                    const net = group.daily_net_position ?? gross - advance;
                    const netLbl = group.daily_net_label;
                    const isExcess = netLbl === "excess_advance" || net < 0;

                    return (
                      <Fragment key={group.date}>
                        {group.entries.map((entry) => (
                          <TableRow key={entry.id}>
                            <TableCell className="tabular-nums text-muted-foreground">
                              {entry.serial}
                            </TableCell>
                            <TableCell className="whitespace-nowrap">{entry.date_label}</TableCell>
                            <TableCell>{entry.started_from}</TableCell>
                            <TableCell className="whitespace-nowrap">
                              {entry.departure_time_label}
                            </TableCell>
                            <TableCell>{entry.destination}</TableCell>
                            <TableCell className="whitespace-nowrap">
                              {entry.arrival_time_label}
                            </TableCell>
                            <TableCell>{entry.means_label}</TableCell>
                            <TableCell className="text-right tabular-nums">
                              {formatBdtLabel(entry.amount)}
                            </TableCell>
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
                          <TableCell colSpan={10} className="px-3 py-3">
                            <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                              <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                Daily summary · {group.date_label}
                              </p>
                              <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                                <span>
                                  <span className="text-muted-foreground">Conveyance: </span>
                                  <span className="font-semibold tabular-nums">
                                    {formatBdtLabel(conveyanceTotal)}
                                  </span>
                                </span>
                                <span>
                                  <span className="text-muted-foreground">Food: </span>
                                  <span className="font-semibold tabular-nums">
                                    {formatBdtLabel(food)}
                                  </span>
                                </span>
                                <span>
                                  <span className="text-muted-foreground">Misc: </span>
                                  <span className="font-semibold tabular-nums">
                                    {formatBdtLabel(misc)}
                                  </span>
                                </span>
                                <span title={TOOLTIPS.gross}>
                                  <span className="text-muted-foreground">Gross: </span>
                                  <span className="font-semibold tabular-nums">
                                    {formatBdtLabel(gross)}
                                  </span>
                                </span>
                                <span title={TOOLTIPS.advance}>
                                  <span className="text-muted-foreground">Advance: </span>
                                  <span className="font-semibold tabular-nums">
                                    {formatBdtLabel(advance)}
                                  </span>
                                </span>
                                <span title={isExcess ? TOOLTIPS.excess : TOOLTIPS.due}>
                                  <span className="text-muted-foreground">
                                    {isExcess ? "Excess Advance: " : "Net Due: "}
                                  </span>
                                  <span className="font-semibold tabular-nums">
                                    {formatBdtLabel(netDisplayAmount(netLbl, net))}
                                  </span>
                                </span>
                              </div>
                            </div>
                            {(group.miscellaneous_description || group.advance_reference) && (
                              <div className="mt-2 flex flex-col gap-0.5 text-xs text-muted-foreground">
                                {group.miscellaneous_description && (
                                  <span>Misc note: {group.miscellaneous_description}</span>
                                )}
                                {group.advance_reference && (
                                  <span>Advance ref: {group.advance_reference}</span>
                                )}
                              </div>
                            )}
                          </TableCell>
                        </TableRow>
                      </Fragment>
                    );
                  })}
                </TableBody>
                <TableFooter>
                  <TableRow>
                    <TableCell colSpan={10} className="px-3 py-3">
                      <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                        <p className="font-semibold">Monthly totals</p>
                        <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                          <span className="font-semibold tabular-nums">
                            Conveyance {formatBdtLabel(monthlyConveyance)}
                          </span>
                          <span className="font-semibold tabular-nums">
                            Food {formatBdtLabel(monthlyFood)}
                          </span>
                          <span className="font-semibold tabular-nums">
                            Misc {formatBdtLabel(monthlyMisc)}
                          </span>
                          <span className="font-semibold tabular-nums" title={TOOLTIPS.gross}>
                            Gross {formatBdtLabel(monthlyGross)}
                          </span>
                          <span className="font-semibold tabular-nums" title={TOOLTIPS.advance}>
                            Advance {formatBdtLabel(monthlyAdvance)}
                          </span>
                          <span
                            className="font-semibold tabular-nums"
                            title={
                              monthlyNetLabel === "excess_advance" || monthlyNet < 0
                                ? TOOLTIPS.excess
                                : TOOLTIPS.due
                            }
                          >
                            {netLabelText(monthlyNetLabel, monthlyNet)}{" "}
                            {formatBdtLabel(netDisplayAmount(monthlyNetLabel, monthlyNet))}
                          </span>
                        </div>
                      </div>
                    </TableCell>
                  </TableRow>
                </TableFooter>
              </Table>
            </div>
          )}
        </>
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
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
          <DialogHeader>
            <DialogTitle>
              {editingEntry ? "Edit conveyance entry" : "Create conveyance entries"}
            </DialogTitle>
            <DialogDescription>
              Reporting month: {MONTH_OPTIONS[month - 1]?.label} {year}. Times use 12-hour AM/PM
              display in reports; values are stored as H:i.
            </DialogDescription>
          </DialogHeader>

          <div className={editingEntry ? "grid gap-4 lg:grid-cols-2" : "space-y-6"}>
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
                            setFormRows((rows) => {
                              const next =
                                rows.length <= 1 ? rows : rows.filter((_, i) => i !== index);
                              setDaySummaries((prev) =>
                                syncDaySummaries(next, prev, entriesData?.groups)
                              );
                              return next;
                            });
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
                          onChange={(e) =>
                            updateFormRow(index, { conveyance_date: e.target.value })
                          }
                        />
                      </div>
                      <div className="space-y-2">
                        <Label>Conveyance Cost (BDT)</Label>
                        <Input
                          type="number"
                          min={0}
                          step="0.01"
                          value={row.amount === "" || row.amount === undefined ? "" : String(row.amount)}
                          onChange={(e) =>
                            updateFormRow(index, {
                              amount: e.target.value === "" ? "" : Number(e.target.value),
                              ...(e.target.value !== "" && Number(e.target.value) !== 0
                                ? { zero_cost_reason: "", zero_cost_other: "" }
                                : {}),
                            })
                          }
                        />
                        <p className="text-xs text-muted-foreground">
                          BDT 0.00 is allowed when a zero-cost reason is provided.
                        </p>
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
                          onChange={(e) =>
                            updateFormRow(index, { departure_time: e.target.value })
                          }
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
                      {Number(row.amount) === 0 && row.amount !== "" && (
                        <>
                          <div className="space-y-2 sm:col-span-2">
                            <Label>Zero-cost reason *</Label>
                            <Select
                              value={row.zero_cost_reason || ""}
                              onValueChange={(value) =>
                                updateFormRow(index, {
                                  zero_cost_reason: value,
                                  zero_cost_other:
                                    value === "other" ? row.zero_cost_other ?? "" : "",
                                })
                              }
                            >
                              <SelectTrigger>
                                <SelectValue placeholder="Select reason for BDT 0.00" />
                              </SelectTrigger>
                              <SelectContent>
                                {ZERO_COST_REASON_OPTIONS.map((opt) => (
                                  <SelectItem key={opt.value} value={opt.value}>
                                    {opt.label}
                                  </SelectItem>
                                ))}
                              </SelectContent>
                            </Select>
                          </div>
                          {row.zero_cost_reason === "other" && (
                            <div className="space-y-2 sm:col-span-2">
                              <Label>Other zero-cost details *</Label>
                              <Input
                                value={row.zero_cost_other ?? ""}
                                onChange={(e) =>
                                  updateFormRow(index, { zero_cost_other: e.target.value })
                                }
                                placeholder="Describe why this trip has no conveyance cost"
                              />
                            </div>
                          )}
                        </>
                      )}
                      <div className="space-y-2 sm:col-span-2">
                        <Label>
                          {Number(row.amount) === 0 && row.amount !== ""
                            ? "Additional remarks"
                            : "Remarks"}
                        </Label>
                        <Textarea
                          value={row.remarks ?? ""}
                          onChange={(e) => updateFormRow(index, { remarks: e.target.value })}
                          rows={2}
                          placeholder={
                            Number(row.amount) === 0 && row.amount !== ""
                              ? "Optional notes (reason is selected above)"
                              : undefined
                          }
                        />
                      </div>
                    </div>
                  </div>
                );
              })}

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
                      const nextRows = [...rows, next];
                      setDaySummaries((prev) =>
                        syncDaySummaries(nextRows, prev, entriesData?.groups)
                      );
                      return nextRows;
                    });
                    setFormDirty(true);
                  }}
                >
                  <Plus className="mr-2 h-4 w-4" />
                  Add Another Entry
                </Button>
              )}
            </div>

            <div className="space-y-4">
              {daySummaries.map((summary) => {
                const preview = formDayPreviews.find((p) => p.date === summary.conveyance_date)
                  ?.preview;
                const dateLabel = summary.conveyance_date
                  ? new Date(`${summary.conveyance_date}T00:00:00`).toLocaleDateString("en-GB", {
                      day: "2-digit",
                      month: "short",
                      year: "numeric",
                    })
                  : "—";
                return (
                  <div
                    key={summary.conveyance_date}
                    className="space-y-3 rounded-lg border border-dashed bg-muted/20 p-3"
                  >
                    <div>
                      <p className="text-sm font-semibold">Daily Additional Costs and Advance</p>
                      <p className="text-xs text-muted-foreground">{dateLabel}</p>
                      <p className="mt-1 text-xs text-amber-800">
                        These values apply once to all trips on this date.
                      </p>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                      <div className="space-y-2">
                        <Label>Food Cost (BDT)</Label>
                        <Input
                          type="number"
                          min={0}
                          step="0.01"
                          value={summary.food_cost || ""}
                          onChange={(e) =>
                            updateDaySummary(summary.conveyance_date, {
                              food_cost: e.target.value === "" ? 0 : Number(e.target.value),
                            })
                          }
                        />
                      </div>
                      <div className="space-y-2">
                        <Label>Miscellaneous Cost (BDT)</Label>
                        <Input
                          type="number"
                          min={0}
                          step="0.01"
                          value={summary.miscellaneous_cost || ""}
                          onChange={(e) =>
                            updateDaySummary(summary.conveyance_date, {
                              miscellaneous_cost:
                                e.target.value === "" ? 0 : Number(e.target.value),
                            })
                          }
                        />
                      </div>
                      {Number(summary.miscellaneous_cost) > 0 && (
                        <div className="space-y-2 sm:col-span-2">
                          <Label>Miscellaneous Description</Label>
                          <Input
                            value={summary.miscellaneous_description ?? ""}
                            onChange={(e) =>
                              updateDaySummary(summary.conveyance_date, {
                                miscellaneous_description: e.target.value,
                              })
                            }
                            placeholder="e.g. Parking fee, toll, ferry charge"
                          />
                        </div>
                      )}
                      <div className="space-y-2">
                        <Label title={TOOLTIPS.advance}>Advance Received (BDT)</Label>
                        <Input
                          type="number"
                          min={0}
                          step="0.01"
                          value={summary.advance_received || ""}
                          onChange={(e) =>
                            updateDaySummary(summary.conveyance_date, {
                              advance_received: e.target.value === "" ? 0 : Number(e.target.value),
                            })
                          }
                        />
                      </div>
                      {Number(summary.advance_received) > 0 && (
                        <div className="space-y-2">
                          <Label>Advance Reference / Note</Label>
                          <Input
                            value={summary.advance_reference ?? ""}
                            onChange={(e) =>
                              updateDaySummary(summary.conveyance_date, {
                                advance_reference: e.target.value,
                              })
                            }
                            placeholder="e.g. Cash advance from office"
                          />
                        </div>
                      )}
                    </div>

                    {preview && (
                      <div className="rounded-md border bg-background px-3 py-2 text-sm">
                        <p className="mb-1 text-xs font-medium uppercase tracking-wide text-muted-foreground">
                          Live preview
                        </p>
                        <div className="grid gap-1 sm:grid-cols-2">
                          <span>
                            Conveyance:{" "}
                            <span className="tabular-nums">
                              {formatBdtLabel(preview.conveyance_total)}
                            </span>
                          </span>
                          <span>
                            Food:{" "}
                            <span className="tabular-nums">
                              {formatBdtLabel(preview.food_cost)}
                            </span>
                          </span>
                          <span>
                            Misc:{" "}
                            <span className="tabular-nums">
                              {formatBdtLabel(preview.miscellaneous_cost)}
                            </span>
                          </span>
                          <span title={TOOLTIPS.gross}>
                            Gross:{" "}
                            <span className="font-medium tabular-nums">
                              {formatBdtLabel(preview.gross_cost)}
                            </span>
                          </span>
                          <span title={TOOLTIPS.advance}>
                            Advance:{" "}
                            <span className="tabular-nums">
                              {formatBdtLabel(preview.advance_received)}
                            </span>
                          </span>
                          <span
                            title={
                              preview.net_label === "excess_advance" ? TOOLTIPS.excess : TOOLTIPS.due
                            }
                          >
                            {preview.net_label === "excess_advance"
                              ? "Excess Advance"
                              : preview.net_label === "due_to_employee"
                                ? "Net Due"
                                : "Balance"}
                            :{" "}
                            <span className="font-semibold tabular-nums">
                              {formatBdtLabel(netDisplayAmount(preview.net_label, preview.net_position))}
                            </span>
                          </span>
                        </div>
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
          </div>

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
            <DialogDescription>
              Provide a reason for rejection. The employee will see this note.
            </DialogDescription>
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
