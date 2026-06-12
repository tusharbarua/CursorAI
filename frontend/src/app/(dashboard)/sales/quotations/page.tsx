"use client";

import { useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { FileText, Plus } from "lucide-react";
import { PermissionGate } from "@/components/auth/permission-gate";
import { QuotationOutcomeBadge } from "@/components/quotations/quotation-outcome-actions";
import { QuotationStatusBadge } from "@/components/quotations/quotation-status-badge";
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
import { useIsSuperAdmin } from "@/hooks/use-can-action";
import { formatBdt, formatDate } from "@/lib/format";
import type { PaginatedResponse } from "@/types/api";
import type { Quotation, QuotationStatus } from "@/types/quotations";

export default function QuotationsPage() {
  const router = useRouter();
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState<string>("all");
  const [outcome, setOutcome] = useState<string>("active");
  const [page, setPage] = useState(1);
  const isSuperAdmin = useIsSuperAdmin();

  const { data, isLoading } = useQuery({
    queryKey: ["quotations", search, status, outcome, page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Quotation>>("/sales/quotations", {
        params: {
          search: search || undefined,
          status: status === "all" ? undefined : status,
          outcome_status: outcome === "active" ? undefined : outcome === "archived" ? "archived" : outcome,
          include_archived: outcome === "archived" ? true : undefined,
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
        title="Quotations"
        description="Solar EPC proposals with PDF export, approval workflow, and conversion"
      >
        <PermissionGate action={ACTION_PERMISSIONS.quotation.create}>
          <Button
            className="bg-emerald-600 hover:bg-emerald-500"
            onClick={() => router.push("/sales/quotations/new")}
          >
            <Plus className="mr-2 h-4 w-4" />
            New quotation
          </Button>
        </PermissionGate>
      </PageHeader>

      <div className="flex flex-wrap items-center gap-3">
        <SearchInput value={search} onChange={setSearch} placeholder="Search quotations…" />
        <Select value={status} onValueChange={(v) => { setStatus(v); setPage(1); }}>
          <SelectTrigger className="w-40">
            <SelectValue placeholder="Status" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All statuses</SelectItem>
            {(["draft", "sent", "under_review", "approved", "rejected", "expired", "converted"] as QuotationStatus[]).map((s) => (
              <SelectItem key={s} value={s}>{s.replace(/_/g, " ")}</SelectItem>
            ))}
          </SelectContent>
        </Select>
        <Select value={outcome} onValueChange={(v) => { setOutcome(v); setPage(1); }}>
          <SelectTrigger className="w-44">
            <SelectValue placeholder="Outcome" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="active">Active list</SelectItem>
            <SelectItem value="pending_decision">Pending decision</SelectItem>
            <SelectItem value="unsold">Unsold</SelectItem>
            <SelectItem value="sold">Sold</SelectItem>
            {isSuperAdmin && <SelectItem value="archived">Archived</SelectItem>}
          </SelectContent>
        </Select>
      </div>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Number</TableHead>
              <TableHead>Customer</TableHead>
              <TableHead>Title</TableHead>
              <TableHead>Date</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Total</TableHead>
              <TableHead />
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={7} className="text-center text-muted-foreground">Loading…</TableCell>
              </TableRow>
            )}
            {data?.data?.map((q) => (
              <TableRow key={q.id}>
                <TableCell className="font-mono text-sm">
                  {q.quotation_number}
                  {q.revision_number > 1 && (
                    <span className="ml-1 text-xs text-muted-foreground">R{q.revision_number}</span>
                  )}
                </TableCell>
                <TableCell>{q.display_customer_name ?? q.customer?.name ?? q.guest_name ?? "—"}</TableCell>
                <TableCell className="max-w-xs truncate">{q.title ?? "Solar proposal"}</TableCell>
                <TableCell>{formatDate(q.quotation_date)}</TableCell>
                <TableCell>
                  <div className="flex flex-wrap gap-1">
                    <QuotationStatusBadge status={q.status} />
                    <QuotationOutcomeBadge outcome={q.outcome_status} />
                  </div>
                </TableCell>
                <TableCell className="text-right tabular-nums font-medium">{formatBdt(q.total_amount)}</TableCell>
                <TableCell className="text-right">
                  <Button variant="ghost" size="sm" asChild>
                    <Link href={`/sales/quotations/${q.id}`}>
                      <FileText className="mr-1 h-4 w-4" />
                      Open
                    </Link>
                  </Button>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      {data?.meta && (
        <PaginationBar meta={data.meta} onPageChange={setPage} />
      )}
    </div>
  );
}
