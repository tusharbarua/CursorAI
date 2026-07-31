"use client";

import { useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { Plus } from "lucide-react";
import { PermissionGate } from "@/components/auth/permission-gate";
import { AgingDashboard } from "@/components/invoices/aging-dashboard";
import { DueWidgets } from "@/components/invoices/due-widgets";
import { InvoiceStatusBadge } from "@/components/invoices/invoice-status-badge";
import { PageHeader } from "@/components/shared/page-header";
import { PaginationBar } from "@/components/shared/pagination-bar";
import { SearchInput } from "@/components/shared/search-input";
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
import { formatBdt, formatDate } from "@/lib/format";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { Invoice, InvoiceAgingSummary, InvoiceStatus, InvoiceType } from "@/types/invoices";

export default function InvoicesPage() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const statusFromUrl = searchParams.get("status") || "all";
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState<string>(statusFromUrl);
  const [invoiceType, setInvoiceType] = useState<string>("all");
  const [page, setPage] = useState(1);

  useEffect(() => {
    setStatus(statusFromUrl);
    setPage(1);
  }, [statusFromUrl]);

  const { data: aging } = useQuery({
    queryKey: ["invoices-aging"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<InvoiceAgingSummary>>(
        "/sales/invoices/aging-summary"
      );
      return res.data;
    },
  });

  const { data, isLoading } = useQuery({
    queryKey: ["invoices", search, status, invoiceType, page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Invoice>>("/sales/invoices", {
        params: {
          search: search || undefined,
          status: status === "all" ? undefined : status,
          invoice_type: invoiceType === "all" ? undefined : invoiceType,
          page,
          per_page: 20,
          sort: "-created_at",
        },
      });
      return res;
    },
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Sales invoices"
        description="VAT-compliant Mushak invoices, progress billing, payments, and AR tracking"
      >
        <PermissionGate action={ACTION_PERMISSIONS.invoice.create}>
          <Button
            className="bg-emerald-600 hover:bg-emerald-500"
            onClick={() => router.push("/sales/invoices/new")}
          >
            <Plus className="mr-2 h-4 w-4" />
            New invoice
          </Button>
        </PermissionGate>
      </PageHeader>

      <DueWidgets summary={aging} />
      <AgingDashboard summary={aging} />

      <div className="flex flex-wrap items-center gap-3">
        <SearchInput value={search} onChange={setSearch} placeholder="Search invoices…" />
        <Select
          value={status}
          onValueChange={(v) => {
            setStatus(v);
            setPage(1);
            const params = new URLSearchParams(searchParams.toString());
            if (v === "all") params.delete("status");
            else params.set("status", v);
            const qs = params.toString();
            router.replace(qs ? `/sales/invoices?${qs}` : "/sales/invoices");
          }}
        >
          <SelectTrigger className="w-44">
            <SelectValue placeholder="Status" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All statuses</SelectItem>
            {(
              ["draft", "unpaid", "partial", "paid", "overdue", "cancelled", "refunded"] as InvoiceStatus[]
            ).map((s) => (
              <SelectItem key={s} value={s}>
                {s.replace(/_/g, " ")}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <Select value={invoiceType} onValueChange={(v) => { setInvoiceType(v); setPage(1); }}>
          <SelectTrigger className="w-44">
            <SelectValue placeholder="Type" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All types</SelectItem>
            {(
              ["standard", "progress", "advance", "final", "credit_note", "debit_note"] as InvoiceType[]
            ).map((t) => (
              <SelectItem key={t} value={t}>
                {t.replace(/_/g, " ")}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Number</TableHead>
              <TableHead>Customer</TableHead>
              <TableHead>Type</TableHead>
              <TableHead>Date</TableHead>
              <TableHead>Due</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Total</TableHead>
              <TableHead className="text-right">Due amt</TableHead>
              <TableHead />
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={9} className="text-center text-muted-foreground">
                  Loading…
                </TableCell>
              </TableRow>
            )}
            {data?.data?.map((inv) => (
              <TableRow key={inv.id}>
                <TableCell className="font-mono text-sm">
                  {inv.invoice_number}
                  {inv.revision_number > 1 && (
                    <span className="ml-1 text-xs text-muted-foreground">R{inv.revision_number}</span>
                  )}
                </TableCell>
                <TableCell>{inv.customer?.name ?? "—"}</TableCell>
                <TableCell className="capitalize text-sm text-muted-foreground">
                  {inv.invoice_type.replace(/_/g, " ")}
                </TableCell>
                <TableCell>{formatDate(inv.invoice_date)}</TableCell>
                <TableCell>{inv.due_date ? formatDate(inv.due_date) : "—"}</TableCell>
                <TableCell>
                  <InvoiceStatusBadge status={inv.status} />
                </TableCell>
                <TableCell className="text-right tabular-nums font-medium">
                  {formatBdt(inv.total_amount)}
                </TableCell>
                <TableCell className="text-right tabular-nums">
                  {formatBdt(inv.balance_amount)}
                </TableCell>
                <TableCell className="text-right">
                  <Button variant="ghost" size="sm" asChild>
                    <Link href={`/sales/invoices/${inv.id}`}>View</Link>
                  </Button>
                </TableCell>
              </TableRow>
            ))}
            {!isLoading && data?.data?.length === 0 && (
              <TableRow>
                <TableCell colSpan={9} className="text-center text-muted-foreground">
                  No invoices found
                </TableCell>
              </TableRow>
            )}
          </TableBody>
        </Table>
      </div>

      {data?.meta && (
        <PaginationBar meta={data.meta} onPageChange={setPage} />
      )}
    </div>
  );
}
