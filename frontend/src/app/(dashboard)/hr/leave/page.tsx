"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus } from "lucide-react";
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
import { formatDate } from "@/lib/format";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { LeaveBalance, LeaveRequest, LeaveType } from "@/types/hr";

export default function LeavePage() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [dialogOpen, setDialogOpen] = useState(false);
  const { data: requests, isLoading } = useQuery({
    queryKey: ["hr-leave-requests", page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<LeaveRequest>>("/hr/leave/requests", {
        params: { page, per_page: 25 },
      });
      return res;
    },
  });

  const { data: leaveTypes } = useQuery({
    queryKey: ["hr-leave-types"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<LeaveType[]>>("/hr/leave/types");
      return res.data;
    },
  });

  const { data: balances } = useQuery({
    queryKey: ["hr-leave-balances"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<LeaveBalance>>("/hr/leave/balances", {
        params: { per_page: 10 },
      });
      return res.data;
    },
  });

  const leaveFields: FormFieldDef[] = [
    { name: "employee_id", label: "Employee ID", type: "number", required: true },
    {
      name: "leave_type_id",
      label: "Leave type",
      type: "select",
      required: true,
      options: leaveTypes?.map((t) => ({ value: String(t.id), label: t.name })) ?? [],
    },
    { name: "start_date", label: "Start date", type: "text", required: true, placeholder: "YYYY-MM-DD" },
    { name: "end_date", label: "End date", type: "text", required: true, placeholder: "YYYY-MM-DD" },
    { name: "reason", label: "Reason", type: "textarea", colSpan: 2 },
  ];

  const createMutation = useMutation({
    mutationFn: async (payload: Record<string, unknown>) => {
      await api.post("/hr/leave/requests", {
        ...payload,
        leave_type_id: Number(payload.leave_type_id),
        employee_id: Number(payload.employee_id),
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["hr-leave-requests"] });
      toast.success("Leave request submitted");
      setDialogOpen(false);
    },
    onError: () => toast.error("Failed to submit leave request"),
  });

  const approveMutation = useMutation({
    mutationFn: async (id: number) => {
      await api.post(`/hr/leave/requests/${id}/approve`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["hr-leave-requests"] });
      toast.success("Leave approved");
    },
    onError: () => toast.error("Failed to approve leave"),
  });

  const rejectMutation = useMutation({
    mutationFn: async ({ id, reason }: { id: number; reason: string }) => {
      await api.post(`/hr/leave/requests/${id}/reject`, { reason });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["hr-leave-requests"] });
      toast.success("Leave rejected");
    },
    onError: () => toast.error("Failed to reject leave"),
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader title="Leave management" description="Requests, balances, and approvals">
        <PermissionGate action={ACTION_PERMISSIONS.leave.create}>
          <Button
            onClick={() => setDialogOpen(true)}
            className="bg-emerald-600 hover:bg-emerald-500"
          >
            <Plus className="mr-2 h-4 w-4" />
            Apply for leave
          </Button>
        </PermissionGate>
      </PageHeader>

      {balances && balances.length > 0 && (
        <div className="rounded-lg border p-4">
          <h3 className="mb-3 text-sm font-medium text-muted-foreground">Leave balances (sample)</h3>
          <div className="flex flex-wrap gap-4 text-sm">
            {balances.slice(0, 5).map((b) => (
              <div key={b.id}>
                <span className="font-medium">{b.leave_type?.name ?? "Leave"}:</span>{" "}
                {b.balance} / {b.allocated}
              </div>
            ))}
          </div>
        </div>
      )}

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Employee</TableHead>
              <TableHead>Type</TableHead>
              <TableHead>From</TableHead>
              <TableHead>To</TableHead>
              <TableHead>Days</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Actions</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={7} className="text-center text-muted-foreground">
                  Loading leave requests…
                </TableCell>
              </TableRow>
            )}
            {!isLoading && !requests?.data?.length && (
              <TableRow>
                <TableCell colSpan={7} className="text-center text-muted-foreground">
                  No leave requests
                </TableCell>
              </TableRow>
            )}
            {requests?.data?.map((req) => (
              <TableRow key={req.id}>
                <TableCell className="font-medium">
                  {req.employee?.full_name ?? req.employee?.first_name ?? `#${req.employee_id}`}
                </TableCell>
                <TableCell>{req.leave_type?.name ?? "—"}</TableCell>
                <TableCell>{formatDate(req.start_date)}</TableCell>
                <TableCell>{formatDate(req.end_date)}</TableCell>
                <TableCell className="tabular-nums">{req.total_days}</TableCell>
                <TableCell>
                  <StatusBadge status={req.status} />
                </TableCell>
                <TableCell className="text-right">
                  {req.status === "pending" && (
                    <div className="flex justify-end gap-2">
                      <PermissionGate action={ACTION_PERMISSIONS.leave.approve}>
                        <Button
                          size="sm"
                          variant="outline"
                          disabled={approveMutation.isPending}
                          onClick={() => approveMutation.mutate(req.id)}
                        >
                          Approve
                        </Button>
                      </PermissionGate>
                      <PermissionGate action={ACTION_PERMISSIONS.leave.reject}>
                        <Button
                          size="sm"
                          variant="outline"
                          onClick={() => {
                            const reason = window.prompt("Rejection reason");
                            if (reason) rejectMutation.mutate({ id: req.id, reason });
                          }}
                        >
                          Reject
                        </Button>
                      </PermissionGate>
                    </div>
                  )}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
        <PaginationBar meta={requests?.meta} page={page} onPageChange={setPage} />
      </div>

      <EntityFormDialog
        open={dialogOpen}
        onOpenChange={setDialogOpen}
        title="Apply for leave"
        fields={leaveFields}
        onSubmit={(values) => createMutation.mutate(values)}
        isSubmitting={createMutation.isPending}
        submitLabel="Submit"
      />
    </div>
  );
}
