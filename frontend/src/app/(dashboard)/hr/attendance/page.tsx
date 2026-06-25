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
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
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
import type { PaginatedResponse } from "@/types/api";
import type { AttendanceRecord } from "@/types/hr";

const ATTENDANCE_FIELDS: FormFieldDef[] = [
  { name: "employee_id", label: "Employee ID", type: "number", required: true },
  { name: "attendance_date", label: "Date", type: "text", required: true, placeholder: "YYYY-MM-DD" },
  { name: "check_in", label: "Check in", type: "text", placeholder: "HH:MM" },
  { name: "check_out", label: "Check out", type: "text", placeholder: "HH:MM" },
  {
    name: "status",
    label: "Status",
    type: "select",
    options: [
      { value: "present", label: "Present" },
      { value: "absent", label: "Absent" },
      { value: "late", label: "Late" },
      { value: "half_day", label: "Half day" },
      { value: "leave", label: "Leave" },
      { value: "holiday", label: "Holiday" },
    ],
  },
  { name: "remarks", label: "Remarks", type: "textarea", colSpan: 2 },
];

function todayIso() {
  return new Date().toISOString().slice(0, 10);
}

export default function AttendancePage() {
  const queryClient = useQueryClient();
  const [date, setDate] = useState(todayIso());
  const [page, setPage] = useState(1);
  const [dialogOpen, setDialogOpen] = useState(false);

  const { data, isLoading } = useQuery({
    queryKey: ["hr-attendance", date, page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<AttendanceRecord>>("/hr/attendance", {
        params: { date, page, per_page: 25 },
      });
      return res;
    },
  });

  const createMutation = useMutation({
    mutationFn: async (payload: Record<string, unknown>) => {
      await api.post("/hr/attendance", payload);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["hr-attendance"] });
      toast.success("Attendance recorded");
      setDialogOpen(false);
    },
    onError: () => toast.error("Failed to record attendance"),
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader title="Attendance" description="Daily attendance register and manual entry">
        <PermissionGate action={ACTION_PERMISSIONS.attendance.create}>
          <Button
            onClick={() => setDialogOpen(true)}
            className="bg-emerald-600 hover:bg-emerald-500"
          >
            <Plus className="mr-2 h-4 w-4" />
            Manual entry
          </Button>
        </PermissionGate>
      </PageHeader>

      <div className="flex items-end gap-4">
        <div className="space-y-2">
          <Label htmlFor="attendance-date">Date</Label>
          <Input
            id="attendance-date"
            type="date"
            value={date}
            onChange={(e) => {
              setDate(e.target.value);
              setPage(1);
            }}
            className="w-[180px]"
          />
        </div>
      </div>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Employee</TableHead>
              <TableHead>Code</TableHead>
              <TableHead>Check in</TableHead>
              <TableHead>Check out</TableHead>
              <TableHead>Hours</TableHead>
              <TableHead>Status</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">
                  Loading attendance…
                </TableCell>
              </TableRow>
            )}
            {!isLoading && !data?.data?.length && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">
                  No records for this date
                </TableCell>
              </TableRow>
            )}
            {data?.data?.map((row) => (
              <TableRow key={row.id}>
                <TableCell className="font-medium">
                  {row.employee?.full_name ?? row.employee?.first_name ?? `#${row.employee_id}`}
                </TableCell>
                <TableCell className="font-mono text-sm">
                  {row.employee?.employee_code ?? "—"}
                </TableCell>
                <TableCell>{row.check_in ?? "—"}</TableCell>
                <TableCell>{row.check_out ?? "—"}</TableCell>
                <TableCell className="tabular-nums">{row.work_hours ?? "—"}</TableCell>
                <TableCell>
                  <StatusBadge status={row.status} />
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
        title="Manual attendance entry"
        fields={ATTENDANCE_FIELDS}
        initialValues={{ attendance_date: date, status: "present" }}
        onSubmit={(values) => createMutation.mutate(values)}
        isSubmitting={createMutation.isPending}
        submitLabel="Save"
      />
    </div>
  );
}
