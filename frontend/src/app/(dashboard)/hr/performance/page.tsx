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
import type { PaginatedResponse } from "@/types/api";
import type { AppraisalCycle } from "@/types/hr";

const CYCLE_FIELDS: FormFieldDef[] = [
  { name: "name", label: "Cycle name", type: "text", required: true },
  { name: "year", label: "Year", type: "number", required: true },
  { name: "start_date", label: "Start date", type: "text", required: true, placeholder: "YYYY-MM-DD" },
  { name: "end_date", label: "End date", type: "text", required: true, placeholder: "YYYY-MM-DD" },
  {
    name: "status",
    label: "Status",
    type: "select",
    options: [
      { value: "draft", label: "Draft" },
      { value: "active", label: "Active" },
      { value: "closed", label: "Closed" },
    ],
  },
];

export default function PerformancePage() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [dialogOpen, setDialogOpen] = useState(false);

  const { data, isLoading } = useQuery({
    queryKey: ["hr-appraisal-cycles", page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<AppraisalCycle>>("/hr/appraisal/cycles", {
        params: { page, per_page: 25 },
      });
      return res;
    },
  });

  const createMutation = useMutation({
    mutationFn: async (payload: Record<string, unknown>) => {
      await api.post("/hr/appraisal/cycles", {
        ...payload,
        year: Number(payload.year),
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["hr-appraisal-cycles"] });
      toast.success("Appraisal cycle created");
      setDialogOpen(false);
    },
    onError: () => toast.error("Failed to create cycle"),
  });

  const now = new Date();

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader title="Performance" description="Appraisal cycles and KPI tracking">
        <PermissionGate action={ACTION_PERMISSIONS.appraisal.create}>
          <Button
            onClick={() => setDialogOpen(true)}
            className="bg-emerald-600 hover:bg-emerald-500"
          >
            <Plus className="mr-2 h-4 w-4" />
            New cycle
          </Button>
        </PermissionGate>
      </PageHeader>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Name</TableHead>
              <TableHead>Year</TableHead>
              <TableHead>Start</TableHead>
              <TableHead>End</TableHead>
              <TableHead>Status</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={5} className="text-center text-muted-foreground">
                  Loading appraisal cycles…
                </TableCell>
              </TableRow>
            )}
            {!isLoading && !data?.data?.length && (
              <TableRow>
                <TableCell colSpan={5} className="text-center text-muted-foreground">
                  No appraisal cycles
                </TableCell>
              </TableRow>
            )}
            {data?.data?.map((cycle) => (
              <TableRow key={cycle.id}>
                <TableCell className="font-medium">{cycle.name}</TableCell>
                <TableCell>{cycle.year}</TableCell>
                <TableCell>{formatDate(cycle.start_date)}</TableCell>
                <TableCell>{formatDate(cycle.end_date)}</TableCell>
                <TableCell>
                  <StatusBadge status={cycle.status} />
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
        title="New appraisal cycle"
        fields={CYCLE_FIELDS}
        initialValues={{ year: now.getFullYear(), status: "draft" }}
        onSubmit={(values) => createMutation.mutate(values)}
        isSubmitting={createMutation.isPending}
        submitLabel="Create"
      />
    </div>
  );
}
