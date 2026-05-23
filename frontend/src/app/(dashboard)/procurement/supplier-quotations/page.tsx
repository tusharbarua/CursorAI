"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useState } from "react";
import { Check } from "lucide-react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
import { PaginationBar } from "@/components/shared/pagination-bar";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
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
import { useCanPerformAction, useIsViewer } from "@/hooks/use-can-action";
import { formatBdt, formatDate } from "@/lib/format";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { SupplierQuotation, SupplierQuotationComparison } from "@/types/procurement";

export default function SupplierQuotationsPage() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [selected, setSelected] = useState<number[]>([]);
  const [comparison, setComparison] = useState<SupplierQuotationComparison[] | null>(null);
  const isViewer = useIsViewer();
  const canSelectQuotation = useCanPerformAction(ACTION_PERMISSIONS.supplierQuotation.select);
  const canCreatePoFromQuotation = useCanPerformAction(ACTION_PERMISSIONS.supplierQuotation.createPo);

  const { data, isLoading } = useQuery({
    queryKey: ["supplier-quotations", page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<SupplierQuotation>>(
        "/procurement/supplier-quotations",
        { params: { page, per_page: 20, sort: "-created_at" } }
      );
      return res;
    },
  });

  const compareMutation = useMutation({
    mutationFn: async () => {
      const { data: res } = await api.post<ApiSuccessResponse<SupplierQuotationComparison[]>>(
        "/procurement/supplier-quotations/compare",
        { quotation_ids: selected }
      );
      return res.data;
    },
    onSuccess: (rows) => {
      setComparison(rows);
      toast.success("Comparison ready");
    },
    onError: () => toast.error("Select at least 2 quotations"),
  });

  const selectMutation = useMutation({
    mutationFn: (id: number) => api.post(`/procurement/supplier-quotations/${id}/select`),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["supplier-quotations"] });
      toast.success("Quotation selected");
    },
  });

  const createPoMutation = useMutation({
    mutationFn: (id: number) => api.post(`/procurement/purchase-orders/from-quotation/${id}`),
    onSuccess: (res) => {
      const poId = res.data?.data?.id;
      toast.success("PO created from quotation");
      if (poId) window.location.href = `/procurement/purchase-orders/${poId}`;
    },
  });

  const toggleSelect = (id: number) => {
    if (isViewer) return;
    setSelected((prev) =>
      prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]
    );
  };

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Supplier quotation comparison"
        description="Compare price, delivery, warranty, and payment terms across vendors"
      >
        <Button
          className="bg-emerald-600 hover:bg-emerald-500"
          disabled={selected.length < 2 || compareMutation.isPending}
          onClick={() => compareMutation.mutate()}
        >
          Compare selected ({selected.length})
        </Button>
      </PageHeader>

      {comparison && (
        <Card>
          <CardHeader>
            <CardTitle className="text-base">Recommendation scores</CardTitle>
          </CardHeader>
          <CardContent>
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Supplier</TableHead>
                  <TableHead className="text-right">Total</TableHead>
                  <TableHead className="text-right">Delivery</TableHead>
                  <TableHead className="text-right">Warranty</TableHead>
                  <TableHead className="text-right">Score</TableHead>
                  <TableHead />
                </TableRow>
              </TableHeader>
              <TableBody>
                {comparison
                  .slice()
                  .sort((a, b) => b.scores.total - a.scores.total)
                  .map((row) => (
                    <TableRow key={row.quotation.id}>
                      <TableCell>{row.quotation.supplier?.name}</TableCell>
                      <TableCell className="text-right tabular-nums">{formatBdt(row.quotation.total_amount)}</TableCell>
                      <TableCell className="text-right">{row.quotation.delivery_days ?? "—"} days</TableCell>
                      <TableCell className="text-right">{row.quotation.warranty_months ?? "—"} mo</TableCell>
                      <TableCell className="text-right font-semibold tabular-nums">
                        {row.scores.total.toFixed(1)}
                      </TableCell>
                      <TableCell className="text-right space-x-1">
                        <PermissionGate action={ACTION_PERMISSIONS.supplierQuotation.select}>
                          <Button size="sm" variant="outline" onClick={() => selectMutation.mutate(row.quotation.id)}>
                            <Check className="mr-1 h-3 w-3" /> Select
                          </Button>
                        </PermissionGate>
                        <PermissionGate action={ACTION_PERMISSIONS.supplierQuotation.createPo}>
                          <Button size="sm" onClick={() => createPoMutation.mutate(row.quotation.id)}>
                            Create PO
                          </Button>
                        </PermissionGate>
                      </TableCell>
                    </TableRow>
                  ))}
              </TableBody>
            </Table>
          </CardContent>
        </Card>
      )}

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead className="w-10" />
              <TableHead>Number</TableHead>
              <TableHead>Supplier</TableHead>
              <TableHead>Date</TableHead>
              <TableHead>Delivery</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Total</TableHead>
              <TableHead className="text-right">Score</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={8} className="text-center text-muted-foreground">Loading…</TableCell>
              </TableRow>
            )}
            {data?.data?.map((q) => (
              <TableRow key={q.id}>
                <TableCell>
                  {!isViewer && (
                    <Checkbox
                      checked={selected.includes(q.id)}
                      onCheckedChange={() => toggleSelect(q.id)}
                      disabled={!canSelectQuotation && !canCreatePoFromQuotation}
                    />
                  )}
                </TableCell>
                <TableCell className="font-mono text-sm">{q.quotation_number}</TableCell>
                <TableCell>{q.supplier?.name ?? "—"}</TableCell>
                <TableCell>{formatDate(q.quotation_date)}</TableCell>
                <TableCell>{q.delivery_days ? `${q.delivery_days} days` : "—"}</TableCell>
                <TableCell>
                  <Badge variant={q.is_selected ? "default" : "outline"} className="capitalize">
                    {q.status}
                  </Badge>
                </TableCell>
                <TableCell className="text-right tabular-nums">{formatBdt(q.total_amount)}</TableCell>
                <TableCell className="text-right tabular-nums">
                  {q.recommendation_score?.toFixed(1) ?? "—"}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      {data?.meta && <PaginationBar meta={data.meta} onPageChange={setPage} />}

      <p className="text-sm text-muted-foreground">
        <Link href="/procurement/purchase-orders" className="text-emerald-600 hover:underline">
          View purchase orders
        </Link>
      </p>
    </div>
  );
}
