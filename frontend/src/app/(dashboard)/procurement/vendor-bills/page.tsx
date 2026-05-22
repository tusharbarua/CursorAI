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
import { formatBdt, formatDate } from "@/lib/format";
import type { PaginatedResponse } from "@/types/api";
import type { VendorBill } from "@/types/procurement";

export default function VendorBillsPage() {
  const { data, isLoading } = useQuery({
    queryKey: ["vendor-bills"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<VendorBill>>(
        "/procurement/vendor-bills",
        { params: { per_page: 25, sort: "-created_at" } }
      );
      return res;
    },
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Vendor bills"
        description="Accounts payable from GRN with VAT input and supplier payments"
      />

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Bill no.</TableHead>
              <TableHead>Supplier</TableHead>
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
                <TableCell colSpan={8} className="text-center text-muted-foreground">Loading…</TableCell>
              </TableRow>
            )}
            {data?.data?.map((bill) => (
              <TableRow key={bill.id}>
                <TableCell className="font-mono text-sm">{bill.bill_number}</TableCell>
                <TableCell>{bill.supplier?.name ?? "—"}</TableCell>
                <TableCell>{formatDate(bill.bill_date)}</TableCell>
                <TableCell>{bill.due_date ? formatDate(bill.due_date) : "—"}</TableCell>
                <TableCell>
                  <Badge variant="outline" className="capitalize">{bill.status}</Badge>
                </TableCell>
                <TableCell className="text-right tabular-nums">{formatBdt(bill.total_amount)}</TableCell>
                <TableCell className="text-right tabular-nums">{formatBdt(bill.balance_amount)}</TableCell>
                <TableCell className="text-right">
                  <Button variant="ghost" size="sm" asChild>
                    <Link href={`/procurement/vendor-bills/${bill.id}`}>View</Link>
                  </Button>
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
