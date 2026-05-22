"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { toast } from "sonner";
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
import { formatBdt } from "@/lib/format";
import type { PaginatedResponse } from "@/types/api";
import type { CreateSupplierPayload, Supplier } from "@/types/crm";

const SUPPLIER_FIELDS: FormFieldDef[] = [
  { name: "name", label: "Supplier name", type: "text", required: true, colSpan: 2 },
  { name: "contact_person", label: "Contact person", type: "text" },
  { name: "phone", label: "Phone", type: "text" },
  { name: "email", label: "Email", type: "email" },
  { name: "tin_number", label: "TIN", type: "text" },
  { name: "bin_number", label: "BIN", type: "text" },
  {
    name: "status",
    label: "Status",
    type: "select",
    options: [
      { value: "active", label: "Active" },
      { value: "inactive", label: "Inactive" },
      { value: "blocked", label: "Blocked" },
    ],
  },
  { name: "payment_terms_days", label: "Payment terms (days)", type: "number" },
  { name: "address", label: "Address", type: "textarea", colSpan: 2 },
  { name: "notes", label: "Notes", type: "textarea", colSpan: 2 },
];

export default function SuppliersPage() {
  const queryClient = useQueryClient();
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("all");
  const [page, setPage] = useState(1);
  const [dialogOpen, setDialogOpen] = useState(false);

  const { data, isLoading } = useQuery({
    queryKey: ["suppliers", search, status, page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Supplier>>(
        "/procurement/suppliers",
        {
          params: {
            search: search || undefined,
            status: status === "all" ? undefined : status,
            page,
            per_page: 25,
          },
        }
      );
      return res;
    },
  });

  const createMutation = useMutation({
    mutationFn: async (payload: CreateSupplierPayload) => {
      await api.post("/procurement/suppliers", payload);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["suppliers"] });
      toast.success("Supplier created");
      setDialogOpen(false);
    },
    onError: () => toast.error("Failed to create supplier"),
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Suppliers"
        description="Vendor master data and accounts payable"
      >
        <Button
          onClick={() => setDialogOpen(true)}
          className="bg-emerald-600 hover:bg-emerald-500"
        >
          <Plus className="mr-2 h-4 w-4" />
          New supplier
        </Button>
      </PageHeader>

      <div className="flex flex-wrap items-center gap-3">
        <SearchInput
          value={search}
          onChange={(v) => {
            setSearch(v);
            setPage(1);
          }}
          placeholder="Search name, code, email…"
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
              <TableHead>Contact</TableHead>
              <TableHead>Payment terms</TableHead>
              <TableHead className="text-right">Opening balance</TableHead>
              <TableHead>Status</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">
                  Loading suppliers…
                </TableCell>
              </TableRow>
            )}
            {!isLoading && !data?.data?.length && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">
                  No suppliers found
                </TableCell>
              </TableRow>
            )}
            {data?.data?.map((supplier) => (
              <TableRow key={supplier.id} className="hover:bg-muted/50">
                <TableCell className="font-mono text-sm">
                  <Link
                    href={`/procurement/suppliers/${supplier.id}`}
                    className="text-emerald-700 hover:underline dark:text-emerald-400"
                  >
                    {supplier.code}
                  </Link>
                </TableCell>
                <TableCell className="font-medium">
                  <Link href={`/procurement/suppliers/${supplier.id}`}>
                    {supplier.name}
                  </Link>
                </TableCell>
                <TableCell>
                  <div className="text-sm">{supplier.phone ?? "—"}</div>
                  {supplier.email && (
                    <div className="text-xs text-muted-foreground">{supplier.email}</div>
                  )}
                </TableCell>
                <TableCell>{supplier.payment_terms_days ?? 0} days</TableCell>
                <TableCell className="text-right tabular-nums">
                  {formatBdt(supplier.opening_balance)}
                </TableCell>
                <TableCell>
                  <StatusBadge status={supplier.status} />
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
        title="New supplier"
        fields={SUPPLIER_FIELDS}
        initialValues={{ status: "active" }}
        onSubmit={(values) => createMutation.mutate(values as CreateSupplierPayload)}
        isSubmitting={createMutation.isPending}
        submitLabel="Create"
      />
    </div>
  );
}
