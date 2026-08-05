"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Pencil, Plus, Trash2 } from "lucide-react";
import { useSearchParams } from "next/navigation";
import { type ReactNode, Suspense, useMemo, useState } from "react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import { EntityFormDialog } from "@/components/shared/entity-form-dialog";
import type { FormFieldDef } from "@/components/shared/entity-form-dialog";
import { PageHeader } from "@/components/shared/page-header";
import { PaginationBar } from "@/components/shared/pagination-bar";
import { StatusBadge } from "@/components/shared/status-badge";
import { Button } from "@/components/ui/button";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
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
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { Department, Designation, LeaveType, Shift } from "@/types/hr";

const DEPARTMENT_FIELDS: FormFieldDef[] = [
  { name: "code", label: "Code", type: "text" },
  { name: "name", label: "Name", type: "text", required: true },
  { name: "description", label: "Description", type: "textarea", colSpan: 2 },
  { name: "is_active", label: "Active", type: "checkbox" },
];

const SHIFT_FIELDS: FormFieldDef[] = [
  { name: "name", label: "Name", type: "text", required: true },
  { name: "start_time", label: "Start time", type: "text", required: true, placeholder: "09:00" },
  { name: "end_time", label: "End time", type: "text", required: true, placeholder: "18:00" },
  { name: "grace_period_minutes", label: "Grace (minutes)", type: "number" },
  { name: "working_hours", label: "Working hours", type: "number" },
  { name: "is_default", label: "Default shift", type: "checkbox" },
  { name: "is_active", label: "Active", type: "checkbox" },
];

type TabKey = "departments" | "designations" | "shifts" | "leave-types";

export default function HrSettingsPage() {
  return (
    <Suspense fallback={<div className="p-6 text-muted-foreground">Loading HR settings…</div>}>
      <HrSettingsContent />
    </Suspense>
  );
}

function HrSettingsContent() {
  const searchParams = useSearchParams();
  const defaultTab = (searchParams.get("tab") as TabKey) || "departments";
  const queryClient = useQueryClient();

  const [tab, setTab] = useState<TabKey>(defaultTab);
  const [page, setPage] = useState(1);
  const [dialogOpen, setDialogOpen] = useState(false);
  const [editing, setEditing] = useState<Record<string, unknown> | null>(null);

  const { data: departments, isLoading: loadingDepts } = useQuery({
    queryKey: ["hr-departments", page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Department>>("/hr/departments", {
        params: { page, per_page: 25 },
      });
      return res;
    },
    enabled: tab === "departments",
  });

  const { data: departmentOptions } = useQuery({
    queryKey: ["hr-departments-options"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Department>>("/hr/departments", {
        params: { per_page: 100, is_active: true },
      });
      return res.data;
    },
    enabled: tab === "designations",
  });

  const { data: designations, isLoading: loadingDesigs } = useQuery({
    queryKey: ["hr-designations", page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Designation>>("/hr/designations", {
        params: { page, per_page: 25 },
      });
      return res;
    },
    enabled: tab === "designations",
  });

  const designationFields: FormFieldDef[] = useMemo(
    () => [
      { name: "name", label: "Name", type: "text", required: true },
      {
        name: "department_id",
        label: "Department",
        type: "select",
        required: true,
        options:
          (departmentOptions ?? []).length > 0
            ? (departmentOptions ?? []).map((d) => ({
                value: String(d.id),
                label: d.name,
              }))
            : [{ value: "__none__", label: "No departments — add a department first" }],
      },
      { name: "description", label: "Description", type: "textarea", colSpan: 2 },
      { name: "is_active", label: "Active", type: "checkbox" },
    ],
    [departmentOptions]
  );

  const { data: shifts, isLoading: loadingShifts } = useQuery({
    queryKey: ["hr-shifts", page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Shift>>("/hr/shifts", {
        params: { page, per_page: 25 },
      });
      return res;
    },
    enabled: tab === "shifts",
  });

  const { data: leaveTypes, isLoading: loadingTypes } = useQuery({
    queryKey: ["hr-leave-types-settings"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<LeaveType[]>>("/hr/leave/types");
      return res.data;
    },
    enabled: tab === "leave-types",
  });

  const invalidate = () => {
    if (tab === "departments") {
      queryClient.invalidateQueries({ queryKey: ["hr-departments"] });
    } else if (tab === "designations") {
      queryClient.invalidateQueries({ queryKey: ["hr-designations"] });
    } else if (tab === "shifts") {
      queryClient.invalidateQueries({ queryKey: ["hr-shifts"] });
    } else {
      queryClient.invalidateQueries({ queryKey: ["hr-leave-types-settings"] });
    }
  };

  const saveMutation = useMutation({
    mutationFn: async (values: Record<string, unknown>) => {
      const id = editing?.id as number | undefined;
      if (tab === "departments") {
        if (id) await api.put(`/hr/departments/${id}`, values);
        else await api.post("/hr/departments", values);
      } else if (tab === "designations") {
        const payload = {
          ...values,
          department_id: values.department_id ? Number(values.department_id) : null,
        };
        if (id) await api.put(`/hr/designations/${id}`, payload);
        else await api.post("/hr/designations", payload);
      } else if (tab === "shifts") {
        const payload = {
          ...values,
          grace_period_minutes: values.grace_period_minutes
            ? Number(values.grace_period_minutes)
            : 0,
          working_hours: values.working_hours ? Number(values.working_hours) : undefined,
        };
        if (id) await api.put(`/hr/shifts/${id}`, payload);
        else await api.post("/hr/shifts", payload);
      }
    },
    onSuccess: () => {
      invalidate();
      toast.success(editing ? "Updated" : "Created");
      setDialogOpen(false);
      setEditing(null);
    },
    onError: () => toast.error("Save failed"),
  });

  const deleteMutation = useMutation({
    mutationFn: async (id: number) => {
      if (tab === "departments") await api.delete(`/hr/departments/${id}`);
      else if (tab === "designations") await api.delete(`/hr/designations/${id}`);
      else if (tab === "shifts") await api.delete(`/hr/shifts/${id}`);
    },
    onSuccess: () => {
      invalidate();
      toast.success("Deleted");
    },
    onError: () => toast.error("Delete failed"),
  });

  const openCreate = () => {
    setEditing(null);
    setDialogOpen(true);
  };

  const openEdit = (row: Record<string, unknown>) => {
    setEditing(row);
    setDialogOpen(true);
  };

  const fieldsForTab = (): FormFieldDef[] => {
    if (tab === "departments") return DEPARTMENT_FIELDS;
    if (tab === "designations") return designationFields;
    return SHIFT_FIELDS;
  };

  const permissionForTab = () => {
    if (tab === "departments") return ACTION_PERMISSIONS.department;
    if (tab === "designations") return ACTION_PERMISSIONS.designation;
    return ACTION_PERMISSIONS.shift;
  };

  const meta =
    tab === "departments"
      ? departments?.meta
      : tab === "designations"
        ? designations?.meta
        : tab === "shifts"
          ? shifts?.meta
          : undefined;

  const isLoading =
    tab === "departments"
      ? loadingDepts
      : tab === "designations"
        ? loadingDesigs
        : tab === "shifts"
          ? loadingShifts
          : loadingTypes;

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader title="HR settings" description="Departments, designations, shifts, and leave types">
        {tab !== "leave-types" && (
          <PermissionGate action={permissionForTab().create}>
            <Button onClick={openCreate} className="bg-emerald-600 hover:bg-emerald-500">
              <Plus className="mr-2 h-4 w-4" />
              Add {tab.replace("-", " ").slice(0, -1)}
            </Button>
          </PermissionGate>
        )}
      </PageHeader>

      <Tabs
        value={tab}
        onValueChange={(v) => {
          setTab(v as TabKey);
          setPage(1);
        }}
      >
        <TabsList>
          <TabsTrigger value="departments">Departments</TabsTrigger>
          <TabsTrigger value="designations">Designations</TabsTrigger>
          <TabsTrigger value="shifts">Shifts</TabsTrigger>
          <TabsTrigger value="leave-types">Leave types</TabsTrigger>
        </TabsList>

        <TabsContent value="departments" className="mt-6">
          <ResourceTable
            isLoading={isLoading}
            emptyMessage="No departments"
            rows={(departments?.data ?? []) as unknown as Array<Record<string, unknown>>}
            columns={[
              { key: "code", label: "Code" },
              { key: "name", label: "Name" },
              {
                key: "is_active",
                label: "Status",
                render: (r) => <StatusBadge status={r.is_active ? "active" : "inactive"} />,
              },
            ]}
            onEdit={openEdit}
            onDelete={(id) => deleteMutation.mutate(id)}
            deletePermission={ACTION_PERMISSIONS.department.delete}
            editPermission={ACTION_PERMISSIONS.department.update}
          />
        </TabsContent>

        <TabsContent value="designations" className="mt-6 space-y-3">
          {(departmentOptions?.length ?? 0) === 0 && !loadingDesigs && (
            <div className="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
              No departments found.{" "}
              <button
                type="button"
                className="font-medium underline"
                onClick={() => {
                  setTab("departments");
                  setPage(1);
                }}
              >
                Add a department
              </button>{" "}
              before creating designations. (Department is selected by name — not raw IDs.)
            </div>
          )}
          <ResourceTable
            isLoading={isLoading}
            emptyMessage="No designations"
            rows={(designations?.data ?? []).map((row) => ({
              ...row,
              department_id: row.department_id != null ? String(row.department_id) : "",
            })) as unknown as Array<Record<string, unknown>>}
            columns={[
              { key: "name", label: "Name" },
              {
                key: "department",
                label: "Department",
                render: (r) => (r.department as Designation["department"])?.name ?? "—",
              },
              {
                key: "is_active",
                label: "Status",
                render: (r) => <StatusBadge status={r.is_active ? "active" : "inactive"} />,
              },
            ]}
            onEdit={openEdit}
            onDelete={(id) => deleteMutation.mutate(id)}
            deletePermission={ACTION_PERMISSIONS.designation.delete}
            editPermission={ACTION_PERMISSIONS.designation.update}
          />
        </TabsContent>

        <TabsContent value="shifts" className="mt-6">
          <ResourceTable
            isLoading={isLoading}
            emptyMessage="No shifts"
            rows={(shifts?.data ?? []) as unknown as Array<Record<string, unknown>>}
            columns={[
              { key: "name", label: "Name" },
              { key: "start_time", label: "Start" },
              { key: "end_time", label: "End" },
              { key: "working_hours", label: "Hours" },
              {
                key: "is_active",
                label: "Status",
                render: (r) => <StatusBadge status={r.is_active ? "active" : "inactive"} />,
              },
            ]}
            onEdit={openEdit}
            onDelete={(id) => deleteMutation.mutate(id)}
            deletePermission={ACTION_PERMISSIONS.shift.delete}
            editPermission={ACTION_PERMISSIONS.shift.update}
          />
        </TabsContent>

        <TabsContent value="leave-types" className="mt-6">
          <div className="rounded-lg border">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Code</TableHead>
                  <TableHead>Name</TableHead>
                  <TableHead>Annual allocation</TableHead>
                  <TableHead>Paid</TableHead>
                  <TableHead>Status</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {isLoading && (
                  <TableRow>
                    <TableCell colSpan={5} className="text-center text-muted-foreground">
                      Loading leave types…
                    </TableCell>
                  </TableRow>
                )}
                {!isLoading && !leaveTypes?.length && (
                  <TableRow>
                    <TableCell colSpan={5} className="text-center text-muted-foreground">
                      No leave types
                    </TableCell>
                  </TableRow>
                )}
                {leaveTypes?.map((t) => (
                  <TableRow key={t.id}>
                    <TableCell className="font-mono text-sm">{t.code}</TableCell>
                    <TableCell className="font-medium">{t.name}</TableCell>
                    <TableCell className="tabular-nums">{t.annual_allocation}</TableCell>
                    <TableCell>{t.is_paid ? "Yes" : "No"}</TableCell>
                    <TableCell>
                      <StatusBadge status={t.is_active ? "active" : "inactive"} />
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
            <p className="border-t px-4 py-3 text-xs text-muted-foreground">
              Leave types are seeded by the system. Create/update API endpoints can be added later.
            </p>
          </div>
        </TabsContent>
      </Tabs>

      {tab !== "leave-types" && meta && (
        <PaginationBar meta={meta} page={page} onPageChange={setPage} />
      )}

      {tab !== "leave-types" && (
        <EntityFormDialog
          open={dialogOpen}
          onOpenChange={(open) => {
            setDialogOpen(open);
            if (!open) setEditing(null);
          }}
          title={editing ? `Edit ${tab.slice(0, -1)}` : `New ${tab.slice(0, -1)}`}
          fields={fieldsForTab()}
          initialValues={editing ?? { is_active: true }}
          onSubmit={(values) => saveMutation.mutate(values)}
          isSubmitting={saveMutation.isPending}
          submitLabel={editing ? "Update" : "Create"}
        />
      )}
    </div>
  );
}

type ColumnDef = {
  key: string;
  label: string;
  render?: (row: Record<string, unknown>) => ReactNode;
};

function ResourceTable({
  isLoading,
  emptyMessage,
  rows,
  columns,
  onEdit,
  onDelete,
  editPermission,
  deletePermission,
}: {
  isLoading: boolean;
  emptyMessage: string;
  rows: Array<Record<string, unknown>>;
  columns: ColumnDef[];
  onEdit: (row: Record<string, unknown>) => void;
  onDelete: (id: number) => void;
  editPermission: { permission: string };
  deletePermission: { permission: string };
}) {
  return (
    <div className="rounded-lg border">
      <Table>
        <TableHeader>
          <TableRow>
            {columns.map((c) => (
              <TableHead key={c.key}>{c.label}</TableHead>
            ))}
            <TableHead className="text-right">Actions</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {isLoading && (
            <TableRow>
              <TableCell colSpan={columns.length + 1} className="text-center text-muted-foreground">
                Loading…
              </TableCell>
            </TableRow>
          )}
          {!isLoading && !rows.length && (
            <TableRow>
              <TableCell colSpan={columns.length + 1} className="text-center text-muted-foreground">
                {emptyMessage}
              </TableCell>
            </TableRow>
          )}
          {rows.map((row) => (
            <TableRow key={row.id as number}>
              {columns.map((c) => (
                <TableCell key={c.key}>
                  {c.render ? c.render(row) : String(row[c.key] ?? "—")}
                </TableCell>
              ))}
              <TableCell className="text-right">
                <div className="flex justify-end gap-2">
                  <PermissionGate action={editPermission}>
                    <Button size="sm" variant="outline" onClick={() => onEdit(row)}>
                      <Pencil className="h-3 w-3" />
                    </Button>
                  </PermissionGate>
                  <PermissionGate action={deletePermission}>
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() => {
                        if (window.confirm("Delete this record?")) onDelete(row.id as number);
                      }}
                    >
                      <Trash2 className="h-3 w-3" />
                    </Button>
                  </PermissionGate>
                </div>
              </TableCell>
            </TableRow>
          ))}
        </TableBody>
      </Table>
    </div>
  );
}
