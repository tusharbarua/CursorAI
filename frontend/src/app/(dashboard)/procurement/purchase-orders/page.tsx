"use client";

import { useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { Plus } from "lucide-react";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PoStatusBadge } from "@/components/procurement/po-status-badge";
import { ProcurementDashboard } from "@/components/procurement/procurement-dashboard";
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
import type { ProcurementDashboardStats, PurchaseOrder, PurchaseOrderStatus } from "@/types/procurement";

export default function PurchaseOrdersPage() {
  const router = useRouter();
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("all");
  const [page, setPage] = useState(1);

  const { data: stats } = useQuery({
    queryKey: ["procurement-dashboard"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<ProcurementDashboardStats>>(
        "/procurement/purchase-orders/dashboard-stats"
      );
      return res.data;
    },
  });

  const { data, isLoading } = useQuery({
    queryKey: ["purchase-orders", search, status, page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<PurchaseOrder>>(
        "/procurement/purchase-orders",
        {
          params: {
            search: search || undefined,
            status: status === "all" ? undefined : status,
            page,
            per_page: 20,
            sort: "-created_at",
          },
        }
      );
      return res;
    },
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Purchase orders"
        description="Solar EPC procurement — PO approval, GRN intake, and vendor AP"
      >
        <PermissionGate action={ACTION_PERMISSIONS.purchaseOrder.submit}>
          <Button
            className="bg-emerald-600 hover:bg-emerald-500"
            onClick={() => router.push("/procurement/purchase-orders/new")}
          >
            <Plus className="mr-2 h-4 w-4" />
            New PO
          </Button>
        </PermissionGate>
      </PageHeader>

      <ProcurementDashboard stats={stats} />

      <div className="flex flex-wrap items-center gap-3">
        <SearchInput value={search} onChange={setSearch} placeholder="Search POs…" />
        <Select value={status} onValueChange={(v) => { setStatus(v); setPage(1); }}>
          <SelectTrigger className="w-48">
            <SelectValue placeholder="Status" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All statuses</SelectItem>
            {(
              [
                "draft",
                "pending_approval",
                "approved",
                "sent",
                "partial_received",
                "received",
                "closed",
                "cancelled",
              ] as PurchaseOrderStatus[]
            ).map((s) => (
              <SelectItem key={s} value={s}>
                {s.replace(/_/g, " ")}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>PO number</TableHead>
              <TableHead>Supplier</TableHead>
              <TableHead>Order date</TableHead>
              <TableHead>Expected delivery</TableHead>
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
            {data?.data?.map((po) => (
              <TableRow key={po.id}>
                <TableCell className="font-mono text-sm">
                  {po.po_number}
                  {po.revision_number > 1 && (
                    <span className="ml-1 text-xs text-muted-foreground">R{po.revision_number}</span>
                  )}
                </TableCell>
                <TableCell>{po.supplier?.name ?? "—"}</TableCell>
                <TableCell>{formatDate(po.order_date)}</TableCell>
                <TableCell>
                  {po.expected_delivery_date ? formatDate(po.expected_delivery_date) : "—"}
                </TableCell>
                <TableCell><PoStatusBadge status={po.status} /></TableCell>
                <TableCell className="text-right tabular-nums font-medium">
                  {formatBdt(po.total_amount)}
                </TableCell>
                <TableCell className="text-right">
                  <Button variant="ghost" size="sm" asChild>
                    <Link href={`/procurement/purchase-orders/${po.id}`}>View</Link>
                  </Button>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      {data?.meta && <PaginationBar meta={data.meta} onPageChange={setPage} />}
    </div>
  );
}
