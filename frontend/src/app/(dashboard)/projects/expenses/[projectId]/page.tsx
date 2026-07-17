"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, Download, FileDown, Minus, Plus } from "lucide-react";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useMemo, useState } from "react";
import { DailyExpenseTable } from "@/components/project-expenses/daily-expense-table";
import { ExpenseDetailModal, ReceivedDetailModal } from "@/components/project-expenses/detail-modal";
import { ProgressBattery } from "@/components/project-expenses/progress-battery";
import { StickyNotesPanel } from "@/components/project-expenses/sticky-notes-panel";
import { PageHeader } from "@/components/shared/page-header";
import { SearchInput } from "@/components/shared/search-input";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { useCanPerformAction } from "@/hooks/use-can-action";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { formatBdt, formatDate } from "@/lib/format";
import {
  deleteNote,
  downloadExpensePdf,
  exportExpenseCsv,
  fetchDailyTable,
  fetchExpenseDashboard,
  fetchExpenseDetails,
  fetchReceivedDetails,
  saveNote,
  upsertProgress,
} from "@/lib/project-expense-api";
import { toast } from "sonner";

type DatePreset = "all" | "today" | "week" | "month" | "custom";

function dateRangeForPreset(preset: DatePreset): { from?: string; to?: string } {
  const today = new Date();
  const to = today.toISOString().slice(0, 10);
  if (preset === "all") return {};
  if (preset === "today") return { from: to, to };
  if (preset === "week") {
    const start = new Date(today);
    start.setDate(start.getDate() - 6);
    return { from: start.toISOString().slice(0, 10), to };
  }
  if (preset === "month") {
    const start = new Date(today.getFullYear(), today.getMonth(), 1);
    return { from: start.toISOString().slice(0, 10), to };
  }
  return {};
}

export default function ProjectExpenseDashboardPage() {
  const params = useParams();
  const projectId = Number(params.projectId);
  const queryClient = useQueryClient();

  const [preset, setPreset] = useState<DatePreset>("all");
  const [customFrom, setCustomFrom] = useState("");
  const [customTo, setCustomTo] = useState("");
  const [search, setSearch] = useState("");
  const [modalDate, setModalDate] = useState<string | null>(null);
  const [modalType, setModalType] = useState<"expense" | "received" | null>(null);

  const canCreate = useCanPerformAction(ACTION_PERMISSIONS.projectExpense.create);
  const canExport = useCanPerformAction(ACTION_PERMISSIONS.projectExpense.export);
  const canPdf = useCanPerformAction(ACTION_PERMISSIONS.projectExpense.pdf);

  const range = useMemo(() => {
    if (preset === "custom") {
      return { from: customFrom || undefined, to: customTo || undefined };
    }
    return dateRangeForPreset(preset);
  }, [preset, customFrom, customTo]);

  const { data: dashboard, isLoading, isError, refetch } = useQuery({
    queryKey: ["project-expense-dashboard", projectId, range],
    queryFn: () => fetchExpenseDashboard(projectId, range),
  });

  const { data: dailyRows = [] } = useQuery({
    queryKey: ["project-expense-daily", projectId, range],
    queryFn: () => fetchDailyTable(projectId, range),
  });

  const { data: expenseDetails = [], isLoading: loadingExpense } = useQuery({
    queryKey: ["project-expense-details", projectId, modalDate],
    queryFn: () => fetchExpenseDetails(projectId, modalDate!),
    enabled: modalType === "expense" && Boolean(modalDate),
  });

  const { data: receivedDetails = [], isLoading: loadingReceived } = useQuery({
    queryKey: ["project-received-details", projectId, modalDate],
    queryFn: () => fetchReceivedDetails(projectId, modalDate!),
    enabled: modalType === "received" && Boolean(modalDate),
  });

  const progressMutation = useMutation({
    mutationFn: ({ date, percent }: { date: string; percent: number }) =>
      upsertProgress(projectId, { entry_date: date, progress_percent: percent }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["project-expense-daily", projectId] });
      queryClient.invalidateQueries({ queryKey: ["project-expense-dashboard", projectId] });
    },
    onError: (err: Error & { response?: { data?: { message?: string } } }) => {
      toast.error(err.response?.data?.message ?? "Could not update progress");
    },
  });

  const handlePdf = async () => {
    try {
      const result = await downloadExpensePdf(projectId, range);
      toast.success(`Downloaded ${result.filename}`);
    } catch (error) {
      const message = error instanceof Error ? error.message : "Failed to generate expense PDF";
      toast.error(message);
    }
  };

  const handleCsv = async () => {
    try {
      const blob = await exportExpenseCsv(projectId, range);
      const url = URL.createObjectURL(blob);
      try {
        const link = document.createElement("a");
        link.href = url;
        link.download = `project-${projectId}-expenses.csv`;
        link.click();
      } finally {
        URL.revokeObjectURL(url);
      }
    } catch (error) {
      const message = error instanceof Error ? error.message : "Failed to export CSV";
      toast.error(message);
    }
  };

  if (isLoading) {
    return <div className="p-6 text-muted-foreground">Loading expense dashboard…</div>;
  }

  if (isError || !dashboard) {
    return (
      <div className="flex flex-1 flex-col items-center justify-center gap-3 p-6">
        <p className="text-sm text-destructive">Could not load expense dashboard.</p>
        <Button type="button" variant="outline" onClick={() => refetch()}>
          Retry
        </Button>
        <Button type="button" variant="ghost" asChild>
          <Link href="/projects/expenses">Back to projects</Link>
        </Button>
      </div>
    );
  }

  return (
    <div className="flex flex-1 flex-col gap-4 p-4 pb-24 sm:gap-6 sm:p-6">
      <PageHeader title={dashboard.project.name} description="Project expense tracking dashboard">
        <Button variant="outline" asChild>
          <Link href="/projects/expenses">
            <ArrowLeft className="mr-2 h-4 w-4" />
            Back
          </Link>
        </Button>
        {canExport && (
          <Button variant="outline" onClick={handleCsv}>
            <Download className="mr-2 h-4 w-4" />
            CSV
          </Button>
        )}
        {canPdf && (
          <Button variant="outline" onClick={handlePdf}>
            <FileDown className="mr-2 h-4 w-4" />
            PDF
          </Button>
        )}
      </PageHeader>

      <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
        <SummaryCard label="Today Expense" value={formatBdt(dashboard.today_expense)} accent="red" />
        <SummaryCard label="Today Received" value={formatBdt(dashboard.today_received)} accent="green" />
        <SummaryCard label="Total Expense" value={formatBdt(dashboard.total_expense)} />
        <SummaryCard label="Outstanding" value={formatBdt(dashboard.outstanding_payment)} />
      </div>

      {canCreate && (
        <div className="sticky top-0 z-10 -mx-4 flex gap-2 bg-background/95 px-4 py-2 backdrop-blur sm:static sm:mx-0 sm:bg-transparent sm:px-0 sm:py-0">
          <Button asChild className="h-12 flex-1 bg-red-600 shadow-sm hover:bg-red-500">
            <Link href={`/projects/expenses/${projectId}/expense/new`}>
              <Minus className="mr-2 h-4 w-4 rotate-90" />
              Add Expense
            </Link>
          </Button>
          <Button asChild className="h-12 flex-1 bg-emerald-600 shadow-sm hover:bg-emerald-500">
            <Link href={`/projects/expenses/${projectId}/received/new`}>
              <Plus className="mr-2 h-4 w-4" />
              Add Received
            </Link>
          </Button>
        </div>
      )}

      <Card>
        <CardHeader className="pb-3">
          <CardTitle className="text-base">Project Summary</CardTitle>
        </CardHeader>
        <CardContent className="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
          <Info label="Customer" value={dashboard.project.customer_name ?? "—"} />
          <Info label="Location" value={dashboard.project.location ?? "—"} />
          <Info label="Days Worked" value={String(dashboard.days_worked)} />
          <Info
            label="Manpower Deployed"
            value={`${dashboard.manpower_total_entries} Person`}
            title={`${dashboard.manpower_unique_names} unique names`}
          />
          <Info label="Total Received" value={formatBdt(dashboard.total_received)} />
          <Info label="Verified Expense" value={formatBdt(dashboard.total_verified_expense)} />
          <Info label="Overflow Payment" value={formatBdt(dashboard.overflow_payment)} />
          <Info label="Last Updated" value={dashboard.last_updated_at ? formatDate(dashboard.last_updated_at) : "—"} />
          <Info label="Updated By" value={dashboard.last_updated_by ?? "—"} />
          <div className="sm:col-span-2 lg:col-span-3">
            <p className="mb-1 text-muted-foreground">Work Completion</p>
            <ProgressBattery percent={dashboard.work_completion_status} />
          </div>
        </CardContent>
      </Card>

      <div className="flex flex-wrap items-center gap-2">
        <Select value={preset} onValueChange={(v) => setPreset(v as DatePreset)}>
          <SelectTrigger className="w-[140px]">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All time</SelectItem>
            <SelectItem value="today">Today</SelectItem>
            <SelectItem value="week">This week</SelectItem>
            <SelectItem value="month">This month</SelectItem>
            <SelectItem value="custom">Custom</SelectItem>
          </SelectContent>
        </Select>
        {preset === "custom" && (
          <>
            <Input type="date" className="w-[150px]" value={customFrom} onChange={(e) => setCustomFrom(e.target.value)} />
            <Input type="date" className="w-[150px]" value={customTo} onChange={(e) => setCustomTo(e.target.value)} />
          </>
        )}
        <SearchInput value={search} onChange={setSearch} placeholder="Search date, notes…" />
      </div>

      <DailyExpenseTable
        rows={dailyRows}
        search={search}
        canEditProgress={canCreate}
        onExpenseClick={(date) => {
          setModalDate(date);
          setModalType("expense");
        }}
        onReceivedClick={(date) => {
          setModalDate(date);
          setModalType("received");
        }}
        onProgressSave={(date, percent) => progressMutation.mutate({ date, percent })}
      />

      <StickyNotesPanel
        notes={dashboard.sticky_notes}
        canAdd={canCreate}
        onSave={async (note, noteId) => {
          await saveNote(projectId, note, noteId);
          queryClient.invalidateQueries({ queryKey: ["project-expense-dashboard", projectId] });
        }}
        onDelete={async (noteId) => {
          await deleteNote(projectId, noteId);
          queryClient.invalidateQueries({ queryKey: ["project-expense-dashboard", projectId] });
        }}
      />

      <ExpenseDetailModal
        open={modalType === "expense"}
        onOpenChange={(open) => !open && setModalType(null)}
        title={modalDate ? `Expenses · ${formatDate(modalDate)}` : "Expenses"}
        lines={expenseDetails}
        loading={loadingExpense}
        projectId={projectId}
      />
      <ReceivedDetailModal
        open={modalType === "received"}
        onOpenChange={(open) => !open && setModalType(null)}
        title={modalDate ? `Received · ${formatDate(modalDate)}` : "Received"}
        lines={receivedDetails}
        loading={loadingReceived}
        projectId={projectId}
      />
    </div>
  );
}

function SummaryCard({
  label,
  value,
  accent,
}: {
  label: string;
  value: string;
  accent?: "red" | "green";
}) {
  return (
    <Card className={accent === "red" ? "border-red-200/60" : accent === "green" ? "border-emerald-200/60" : ""}>
      <CardContent className="p-3 sm:p-4">
        <p className="text-xs text-muted-foreground">{label}</p>
        <p
          className={`text-lg font-semibold tabular-nums ${
            accent === "red" ? "text-red-600" : accent === "green" ? "text-emerald-600" : ""
          }`}
        >
          {value}
        </p>
      </CardContent>
    </Card>
  );
}

function Info({ label, value, title }: { label: string; value: string; title?: string }) {
  return (
    <div title={title}>
      <p className="text-muted-foreground">{label}</p>
      <p className="font-medium">{value}</p>
    </div>
  );
}
