"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Pencil, Plus, Trash2 } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import {
  EntityFormDialog,
  type FormFieldDef,
} from "@/components/shared/entity-form-dialog";
import { PageHeader } from "@/components/shared/page-header";
import { PaginationBar } from "@/components/shared/pagination-bar";
import { SearchInput } from "@/components/shared/search-input";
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
import type { PaginatedResponse } from "@/types/api";
import type { CreateWarehousePayload, Warehouse } from "@/types/inventory";

const WAREHOUSE_FIELDS: FormFieldDef[] = [
  { name: "code", label: "Code", type: "text" },
  { name: "name", label: "Name", type: "text", required: true },
  {
    name: "type",
    label: "Type",
    type: "select",
    options: [
      { value: "main", label: "Main" },
      { value: "site", label: "Site" },
      { value: "transit", label: "Transit" },
      { value: "damaged", label: "Damaged" },
    ],
  },
  { name: "district", label: "District", type: "text" },
  { name: "address", label: "Address", type: "textarea", colSpan: 2 },
  { name: "is_default", label: "Default warehouse", type: "checkbox" },
  { name: "is_active", label: "Active", type: "checkbox" },
];

export default function WarehousesPage() {
  const queryClient = useQueryClient();
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const [dialogOpen, setDialogOpen] = useState(false);
  const [editing, setEditing] = useState<Warehouse | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ["warehouses", search, page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Warehouse>>(
        "/inventory/warehouses",
        { params: { search: search || undefined, page, per_page: 25 } }
      );
      return res;
    },
  });

  const saveMutation = useMutation({
    mutationFn: async (payload: CreateWarehousePayload) => {
      if (editing) {
        await api.put(`/inventory/warehouses/${editing.id}`, payload);
      } else {
        await api.post("/inventory/warehouses", payload);
      }
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["warehouses"] });
      toast.success(editing ? "Warehouse updated" : "Warehouse created");
      setDialogOpen(false);
      setEditing(null);
    },
    onError: () => toast.error("Failed to save warehouse"),
  });

  const deleteMutation = useMutation({
    mutationFn: async (id: number) => {
      await api.delete(`/inventory/warehouses/${id}`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["warehouses"] });
      toast.success("Warehouse deleted");
    },
    onError: () => toast.error("Failed to delete warehouse"),
  });

  const openCreate = () => {
    setEditing(null);
    setDialogOpen(true);
  };

  const openEdit = (warehouse: Warehouse) => {
    setEditing(warehouse);
    setDialogOpen(true);
  };

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader title="Warehouses" description="Storage locations across sites and projects">
        <PermissionGate action={ACTION_PERMISSIONS.inventory.warehouseCreate}>
          <Button onClick={openCreate} className="bg-emerald-600 hover:bg-emerald-500">
            <Plus className="mr-2 h-4 w-4" />
            New warehouse
          </Button>
        </PermissionGate>
      </PageHeader>

      <SearchInput
        value={search}
        onChange={(v) => {
          setSearch(v);
          setPage(1);
        }}
        placeholder="Search code or name…"
      />

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Code</TableHead>
              <TableHead>Name</TableHead>
              <TableHead>Type</TableHead>
              <TableHead>District</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="w-[100px]" />
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">
                  Loading warehouses…
                </TableCell>
              </TableRow>
            )}
            {!isLoading && !data?.data?.length && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">
                  No warehouses found
                </TableCell>
              </TableRow>
            )}
            {data?.data?.map((wh) => (
              <TableRow key={wh.id}>
                <TableCell className="font-mono text-sm">{wh.code}</TableCell>
                <TableCell className="font-medium">
                  {wh.name}
                  {wh.is_default && (
                    <span className="ml-2 text-xs text-emerald-600">(default)</span>
                  )}
                </TableCell>
                <TableCell className="capitalize">{wh.type ?? "—"}</TableCell>
                <TableCell>{wh.district ?? "—"}</TableCell>
                <TableCell>
                  <StatusBadge status={wh.is_active ? "active" : "inactive"} />
                </TableCell>
                <TableCell>
                  <div className="flex gap-1">
                    <PermissionGate action={ACTION_PERMISSIONS.inventory.warehouseUpdate}>
                      <Button variant="ghost" size="icon" onClick={() => openEdit(wh)}>
                        <Pencil className="h-4 w-4" />
                      </Button>
                    </PermissionGate>
                    <PermissionGate action={ACTION_PERMISSIONS.inventory.warehouseDelete}>
                      <Button
                        variant="ghost"
                        size="icon"
                        onClick={() => deleteMutation.mutate(wh.id)}
                      >
                        <Trash2 className="h-4 w-4 text-destructive" />
                      </Button>
                    </PermissionGate>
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
        onOpenChange={(open) => {
          setDialogOpen(open);
          if (!open) setEditing(null);
        }}
        title={editing ? "Edit warehouse" : "New warehouse"}
        fields={WAREHOUSE_FIELDS}
        initialValues={
          editing
            ? { ...editing, is_active: editing.is_active ?? true, is_default: editing.is_default ?? false }
            : { type: "main", is_active: true, is_default: false }
        }
        onSubmit={(values) => saveMutation.mutate(values as CreateWarehousePayload)}
        isSubmitting={saveMutation.isPending}
      />
    </div>
  );
}
