"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Download, Plus } from "lucide-react";
import Link from "next/link";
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
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { formatBdt } from "@/lib/format";
import type { PaginatedResponse } from "@/types/api";
import type { CreateCustomerPayload, Customer } from "@/types/crm";

const CUSTOMER_FIELDS: FormFieldDef[] = [
  { name: "name", label: "Company / Name", type: "text", required: true, colSpan: 2 },
  { name: "contact_person", label: "Contact person", type: "text" },
  {
    name: "customer_type",
    label: "Type",
    type: "select",
    options: [
      { value: "residential", label: "Residential" },
      { value: "commercial", label: "Commercial" },
      { value: "industrial", label: "Industrial" },
      { value: "government", label: "Government" },
    ],
  },
  { name: "email", label: "Email", type: "email" },
  { name: "phone", label: "Phone", type: "text" },
  { name: "district", label: "District", type: "text" },
  { name: "credit_limit", label: "Credit limit", type: "number", step: "0.01" },
  {
    name: "status",
    label: "Status",
    type: "select",
    options: [
      { value: "active", label: "Active" },
      { value: "prospect", label: "Prospect" },
      { value: "inactive", label: "Inactive" },
      { value: "blocked", label: "Blocked" },
    ],
  },
  { name: "billing_address", label: "Billing address", type: "textarea", colSpan: 2 },
  { name: "notes", label: "Notes", type: "textarea", colSpan: 2 },
];

function downloadCsv(rows: Record<string, unknown>[], filename: string) {
  if (!rows.length) {
    toast.error("No data to export");
    return;
  }
  const headers = Object.keys(rows[0]);
  const csv = [
    headers.join(","),
    ...rows.map((row) =>
      headers.map((h) => `"${String(row[h] ?? "").replace(/"/g, '""')}"`).join(",")
    ),
  ].join("\n");
  const blob = new Blob([csv], { type: "text/csv" });
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = filename;
  a.click();
  URL.revokeObjectURL(url);
}

export default function CustomersPage() {
  const queryClient = useQueryClient();
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState<string>("all");
  const [page, setPage] = useState(1);
  const [dialogOpen, setDialogOpen] = useState(false);

  const { data, isLoading } = useQuery({
    queryKey: ["customers", search, status, page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Customer>>("/sales/customers", {
        params: {
          search: search || undefined,
          status: status === "all" ? undefined : status,
          page,
          per_page: 25,
        },
      });
      return res;
    },
  });

  const createMutation = useMutation({
    mutationFn: async (payload: CreateCustomerPayload) => {
      await api.post("/sales/customers", payload);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["customers"] });
      toast.success("Customer created");
      setDialogOpen(false);
    },
    onError: () => toast.error("Failed to create customer"),
  });

  const exportMutation = useMutation({
    mutationFn: async () => {
      const { data: res } = await api.get<{ data: Record<string, unknown>[] }>(
        "/sales/customers/export",
        { params: { status: status === "all" ? undefined : status } }
      );
      return res.data;
    },
    onSuccess: (rows) => {
      downloadCsv(rows, `customers-${new Date().toISOString().slice(0, 10)}.csv`);
      toast.success("Export downloaded");
    },
    onError: () => toast.error("Export failed"),
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Customers"
        description="Customer master data, credit limits, and receivables"
      >
        <PermissionGate action={ACTION_PERMISSIONS.customer.export}>
          <Button
            variant="outline"
            onClick={() => exportMutation.mutate()}
            disabled={exportMutation.isPending}
          >
            <Download className="mr-2 h-4 w-4" />
            Export
          </Button>
        </PermissionGate>
        <PermissionGate action={ACTION_PERMISSIONS.customer.create}>
          <Button
            onClick={() => setDialogOpen(true)}
            className="bg-emerald-600 hover:bg-emerald-500"
          >
            <Plus className="mr-2 h-4 w-4" />
            New customer
          </Button>
        </PermissionGate>
      </PageHeader>

      <div className="flex flex-wrap items-center gap-3">
        <SearchInput
          value={search}
          onChange={(v) => {
            setSearch(v);
            setPage(1);
          }}
          placeholder="Search name, code, email, phone…"
        />
        <Select
          value={status}
          onValueChange={(v) => {
            setStatus(v);
            setPage(1);
          }}
        >
          <SelectTrigger className="w-[160px]">
            <SelectValue placeholder="Status" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All statuses</SelectItem>
            <SelectItem value="active">Active</SelectItem>
            <SelectItem value="prospect">Prospect</SelectItem>
            <SelectItem value="inactive">Inactive</SelectItem>
            <SelectItem value="blocked">Blocked</SelectItem>
          </SelectContent>
        </Select>
      </div>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Code</TableHead>
              <TableHead>Name</TableHead>
              <TableHead>Type</TableHead>
              <TableHead>Contact</TableHead>
              <TableHead>District</TableHead>
              <TableHead className="text-right">Credit limit</TableHead>
              <TableHead>Status</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={7} className="text-center text-muted-foreground">
                  Loading customers…
                </TableCell>
              </TableRow>
            )}
            {!isLoading && !data?.data?.length && (
              <TableRow>
                <TableCell colSpan={7} className="text-center text-muted-foreground">
                  No customers found
                </TableCell>
              </TableRow>
            )}
            {data?.data?.map((customer) => (
              <TableRow key={customer.id} className="cursor-pointer hover:bg-muted/50">
                <TableCell className="font-mono text-sm">
                  <Link
                    href={`/sales/customers/${customer.id}`}
                    className="text-emerald-700 hover:underline dark:text-emerald-400"
                  >
                    {customer.code}
                  </Link>
                </TableCell>
                <TableCell className="font-medium">
                  <Link href={`/sales/customers/${customer.id}`}>{customer.name}</Link>
                </TableCell>
                <TableCell className="capitalize text-muted-foreground">
                  {customer.customer_type ?? "—"}
                </TableCell>
                <TableCell>
                  <div className="text-sm">{customer.phone ?? "—"}</div>
                  {customer.email && (
                    <div className="text-xs text-muted-foreground">{customer.email}</div>
                  )}
                </TableCell>
                <TableCell>{customer.district ?? "—"}</TableCell>
                <TableCell className="text-right tabular-nums">
                  {formatBdt(customer.credit_limit)}
                </TableCell>
                <TableCell>
                  <StatusBadge status={customer.status} />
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
        title="New customer"
        fields={CUSTOMER_FIELDS}
        initialValues={{ status: "active", customer_type: "commercial" }}
        onSubmit={(values) => createMutation.mutate(values as CreateCustomerPayload)}
        isSubmitting={createMutation.isPending}
        submitLabel="Create"
      />
    </div>
  );
}
