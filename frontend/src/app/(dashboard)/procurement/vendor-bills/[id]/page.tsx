"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useState } from "react";
import { toast } from "sonner";
import { VendorPaymentModal } from "@/components/procurement/vendor-payment-modal";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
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
import type { ApiSuccessResponse } from "@/types/api";
import type { RecordVendorPaymentPayload, VendorBill } from "@/types/procurement";

export default function VendorBillDetailPage() {
  const params = useParams();
  const id = Number(params.id);
  const queryClient = useQueryClient();
  const [paymentOpen, setPaymentOpen] = useState(false);

  const { data: bill, isLoading } = useQuery({
    queryKey: ["vendor-bill", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<VendorBill>>(`/procurement/vendor-bills/${id}`);
      return res.data;
    },
  });

  const paymentMutation = useMutation({
    mutationFn: (payload: RecordVendorPaymentPayload) =>
      api.post(`/procurement/vendor-bills/${id}/payments`, payload),
    onSuccess: () => {
      setPaymentOpen(false);
      queryClient.invalidateQueries({ queryKey: ["vendor-bill", id] });
      toast.success("Payment recorded");
    },
    onError: () => toast.error("Payment failed"),
  });

  if (isLoading || !bill) {
    return <div className="flex flex-1 items-center justify-center p-6 text-muted-foreground">Loading bill…</div>;
  }

  const canPay = ["posted", "partial"].includes(bill.status) && bill.balance_amount > 0;

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader title={bill.bill_number} description={bill.supplier?.name ?? "Vendor bill"}>
        {canPay && (
          <PermissionGate action={ACTION_PERMISSIONS.purchaseOrder.vendorPay}>
            <Button className="bg-emerald-600 hover:bg-emerald-500" onClick={() => setPaymentOpen(true)}>
              Pay supplier
            </Button>
          </PermissionGate>
        )}
      </PageHeader>

      <div className="grid gap-4 sm:grid-cols-4">
        {[
          { label: "Subtotal", value: formatBdt(bill.subtotal) },
          { label: "VAT input", value: formatBdt(bill.vat_amount) },
          { label: "Total", value: formatBdt(bill.total_amount) },
          { label: "Balance due", value: formatBdt(bill.balance_amount) },
        ].map((item) => (
          <Card key={item.label}>
            <CardHeader className="pb-2">
              <CardTitle className="text-xs text-muted-foreground">{item.label}</CardTitle>
            </CardHeader>
            <CardContent>
              <div className="text-lg font-semibold tabular-nums">{item.value}</div>
            </CardContent>
          </Card>
        ))}
      </div>

      <div className="flex flex-wrap gap-4 text-sm text-muted-foreground">
        <span>Bill date: {formatDate(bill.bill_date)}</span>
        <span>Due: {bill.due_date ? formatDate(bill.due_date) : "—"}</span>
        <Badge className="capitalize">{bill.status}</Badge>
        {bill.supplier_invoice_no && <span>Supplier inv: {bill.supplier_invoice_no}</span>}
      </div>

      <Card>
        <CardHeader><CardTitle className="text-base">Payments</CardTitle></CardHeader>
        <CardContent>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Receipt</TableHead>
                <TableHead>Date</TableHead>
                <TableHead>Method</TableHead>
                <TableHead className="text-right">Amount</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {bill.payments?.length ? (
                bill.payments.map((p) => (
                  <TableRow key={p.id}>
                    <TableCell className="font-mono text-sm">{p.receipt_number ?? p.payment_number}</TableCell>
                    <TableCell>{formatDate(p.payment_date)}</TableCell>
                    <TableCell className="capitalize">{p.payment_method.replace(/_/g, " ")}</TableCell>
                    <TableCell className="text-right tabular-nums">{formatBdt(p.amount)}</TableCell>
                  </TableRow>
                ))
              ) : (
                <TableRow>
                  <TableCell colSpan={4} className="text-center text-muted-foreground">No payments yet</TableCell>
                </TableRow>
              )}
            </TableBody>
          </Table>
        </CardContent>
      </Card>

      {bill.purchase_order_id && (
        <Link href={`/procurement/purchase-orders/${bill.purchase_order_id}`} className="text-sm text-emerald-600 hover:underline">
          View linked purchase order
        </Link>
      )}

      <PermissionGate action={ACTION_PERMISSIONS.purchaseOrder.vendorPay}>
        <VendorPaymentModal
          bill={bill}
          open={paymentOpen}
          onOpenChange={setPaymentOpen}
          onSubmit={async (payload) => { await paymentMutation.mutateAsync(payload); }}
          loading={paymentMutation.isPending}
        />
      </PermissionGate>
    </div>
  );
}
