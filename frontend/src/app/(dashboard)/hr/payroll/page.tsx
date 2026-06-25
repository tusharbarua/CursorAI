"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Play, Plus } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import { EntityFormDialog } from "@/components/shared/entity-form-dialog";
import type { FormFieldDef } from "@/components/shared/entity-form-dialog";
import { PageHeader } from "@/components/shared/page-header";
import { PaginationBar } from "@/components/shared/pagination-bar";
import { StatusBadge } from "@/components/shared/status-badge";
import { Button } from "@/components/ui/button";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { formatBdt, formatDate } from "@/lib/format";
import type { PaginatedResponse } from "@/types/api";
import type { PayrollPeriod } from "@/types/hr";

const MONTHS = [
  "Jan", "Feb", "Mar", "Apr", "May", "Jun",
  "Jul", "Aug", "Sep", "Oct", "Nov", "Dec",
];

const PERIOD_FIELDS: FormFieldDef[] = [
  { name: "period_number", label: "Period number", type: "text", placeholder: "Auto if blank" },
  { name: "month", label: "Month", type: "number", required: true },
  { name: "year", label: "Year", type: "number", required: true },
  { name: "start_date", label: "Start date", type: "text", required: true, placeholder: "YYYY-MM-DD" },
  { name: "end_date", label: "End date", type: "text", required: true, placeholder: "YYYY-MM-DD" },
];

export default function PayrollPage() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [dialogOpen, setDialogOpen] = useState(false);

  const { data, isLoading } = useQuery({
    queryKey: ["hr-payroll-periods", page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<PayrollPeriod>>("/hr/payroll/periods", {
        params: { page, per_page: 25 },
      });
      return res;
    },
  });

  const createMutation = useMutation({
    mutationFn: async (payload: Record<string, unknown>) => {
      await api.post("/hr/payroll/periods", {
        ...payload,
        month: Number(payload.month),
        year: Number(payload.year),
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["hr-payroll-periods"] });
      toast.success("Payroll period created");
      setDialogOpen(false);
    },
    onError: () => toast.error("Failed to create period"),
  });

  const runMutation = useMutation({
    mutationFn: async (id: number) => {
      await api.post(`/hr/payroll/periods/${id}/run`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["hr-payroll-periods"] });
      toast.success("Payroll run completed");
    },
    onError: () => toast.error("Payroll run failed"),
  });

  const approveMutation = useMutation({
    mutationFn: async (id: number) => {
      await api.post(`/hr/payroll/periods/${id}/approve`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["hr-payroll-periods"] });
      toast.success("Payroll period approved");
    },
    onError: () => toast.error("Failed to approve payroll"),
  });

  const now = new Date();

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader title="Payroll" description="Payroll periods, runs, and approvals">
        <PermissionGate action={ACTION_PERMISSIONS.payroll.create}>
          <Button
            onClick={() => setDialogOpen(true)}
            className="bg-emerald-600 hover:bg-emerald-500"
          >
            <Plus className="mr-2 h-4 w-4" />
            New period
          </Button>
        </PermissionGate>
      </PageHeader>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Period</TableHead>
              <TableHead>Month</TableHead>
              <TableHead>Dates</TableHead>
              <TableHead className="text-right">Gross</TableHead>
              <TableHead className="text-right">Net</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Actions</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={7} className="text-center text-muted-foreground">
                  Loading payroll periods…
                </TableCell>
              </TableRow>
            )}
            {!isLoading && !data?.data?.length && (
              <TableRow>
                <TableCell colSpan={7} className="text-center text-muted-foreground">
                  No payroll periods
                </TableCell>
              </TableRow>
            )}
            {data?.data?.map((period) => (
              <TableRow key={period.id}>
                <TableCell className="font-mono text-sm">{period.period_number}</TableCell>
                <TableCell>
                  {MONTHS[period.month - 1]} {period.year}
                </TableCell>
                <TableCell className="text-sm text-muted-foreground">
                  {formatDate(period.start_date)} – {formatDate(period.end_date)}
                </TableCell>
                <TableCell className="text-right tabular-nums">{formatBdt(period.total_gross)}</TableCell>
                <TableCell className="text-right tabular-nums">{formatBdt(period.total_net)}</TableCell>
                <TableCell>
                  <StatusBadge status={period.status} />
                </TableCell>
                <TableCell className="text-right">
                  <div className="flex justify-end gap-2">
                    {period.status === "draft" && (
                      <PermissionGate action={ACTION_PERMISSIONS.payroll.run}>
                        <Button
                          size="sm"
                          variant="outline"
                          disabled={runMutation.isPending}
                          onClick={() => runMutation.mutate(period.id)}
                        >
                          <Play className="mr-1 h-3 w-3" />
                          Run
                        </Button>
                      </PermissionGate>
                    )}
                    {(period.status === "processing" || period.status === "draft") && (
                      <PermissionGate action={ACTION_PERMISSIONS.payroll.approve}>
                        <Button
                          size="sm"
                          variant="outline"
                          disabled={approveMutation.isPending}
                          onClick={() => approveMutation.mutate(period.id)}
                        >
                          Approve
                        </Button>
                      </PermissionGate>
                    )}
                  </div>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
        <PaginationBar meta={data?.meta} page={page} onPageChange={setPage} />
      </div>

      <EntityFormDialog
        open={dialogOpen}
        onOpenChange={setDialogOpen}
        title="New payroll period"
        fields={PERIOD_FIELDS}
        initialValues={{
          month: now.getMonth() + 1,
          year: now.getFullYear(),
        }}
        onSubmit={(values) => createMutation.mutate(values)}
        isSubmitting={createMutation.isPending}
        submitLabel="Create"
      />
    </div>
  );
}
