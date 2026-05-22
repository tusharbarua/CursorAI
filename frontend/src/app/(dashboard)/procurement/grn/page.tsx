"use client";

import { useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { PageHeader } from "@/components/shared/page-header";
import { PaginationBar } from "@/components/shared/pagination-bar";
import { Badge } from "@/components/ui/badge";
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
import { formatDate } from "@/lib/format";
import type { PaginatedResponse } from "@/types/api";
import type { GoodsReceivedNote } from "@/types/procurement";

export default function GrnListPage() {
  const { data, isLoading } = useQuery({
    queryKey: ["goods-received-notes"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<GoodsReceivedNote>>(
        "/procurement/goods-received-notes",
        { params: { per_page: 25, sort: "-created_at" } }
      );
      return res;
    },
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Goods received notes"
        description="GRN intake, partial receipts, and warehouse stock updates"
      />

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>GRN no.</TableHead>
              <TableHead>PO</TableHead>
              <TableHead>Supplier</TableHead>
              <TableHead>Received</TableHead>
              <TableHead>Status</TableHead>
              <TableHead />
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">Loading…</TableCell>
              </TableRow>
            )}
            {data?.data?.map((grn) => (
              <TableRow key={grn.id}>
                <TableCell className="font-mono text-sm">{grn.grn_number}</TableCell>
                <TableCell>
                  <Link href={`/procurement/purchase-orders/${grn.purchase_order_id}`} className="text-emerald-600 hover:underline">
                    PO #{grn.purchase_order_id}
                  </Link>
                </TableCell>
                <TableCell>{grn.supplier?.name ?? "—"}</TableCell>
                <TableCell>{formatDate(grn.received_date)}</TableCell>
                <TableCell>
                  <Badge variant={grn.status === "posted" ? "default" : "outline"} className="capitalize">
                    {grn.status}
                  </Badge>
                </TableCell>
                <TableCell className="text-right">
                  {grn.vendor_bill_id ? (
                    <Button variant="ghost" size="sm" asChild>
                      <Link href={`/procurement/vendor-bills/${grn.vendor_bill_id}`}>Bill</Link>
                    </Button>
                  ) : grn.status === "posted" ? (
                    <span className="text-xs text-muted-foreground">Bill pending</span>
                  ) : null}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      {data?.meta && <PaginationBar meta={data.meta} onPageChange={() => {}} />}
    </div>
  );
}
