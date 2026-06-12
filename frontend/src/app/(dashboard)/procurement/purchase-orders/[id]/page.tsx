"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useParams, useRouter } from "next/navigation";
import { Download, Mail, Package, Send, Trash2 } from "lucide-react";
import { useEffect, useMemo, useState } from "react";
import { toast } from "sonner";
import { PoApprovalTimeline } from "@/components/procurement/po-approval-timeline";
import { PoLineBuilder } from "@/components/procurement/po-line-builder";
import { PoPdfPreview } from "@/components/procurement/po-pdf-preview";
import { PoStatusBadge } from "@/components/procurement/po-status-badge";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { Textarea } from "@/components/ui/textarea";
import api from "@/lib/api";
import { getApiErrorMessage } from "@/lib/api-error";
import { useIsSuperAdmin } from "@/hooks/use-can-action";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { fetchPurchaseOrderPdfBlob, openPdfBlob } from "@/lib/procurement-api";
import { formatBdt, formatDate } from "@/lib/format";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { GoodsReceivedNote, PurchaseOrder, PurchaseOrderLine, VendorBill } from "@/types/procurement";

export default function PurchaseOrderDetailPage() {
  const params = useParams();
  const router = useRouter();
  const id = Number(params.id);
  const queryClient = useQueryClient();
  const isSuperAdmin = useIsSuperAdmin();
  const [tab, setTab] = useState("lines");
  const [emailOpen, setEmailOpen] = useState(false);
  const [grnOpen, setGrnOpen] = useState(false);
  const [approveOpen, setApproveOpen] = useState(false);
  const [deleteOpen, setDeleteOpen] = useState(false);
  const [emailTo, setEmailTo] = useState("");
  const [approveComment, setApproveComment] = useState("");
  const [approveLevel, setApproveLevel] = useState("procurement");
  const [lines, setLines] = useState<PurchaseOrderLine[]>([]);
  const [paymentTerms, setPaymentTerms] = useState("");
  const [generalTermsOverride, setGeneralTermsOverride] = useState("");
  const [deliveryAddress, setDeliveryAddress] = useState("");
  const [expectedDelivery, setExpectedDelivery] = useState("");
  const [grnWarehouse, setGrnWarehouse] = useState("");
  const [grnNotes, setGrnNotes] = useState("");

  const { data: po, isLoading } = useQuery({
    queryKey: ["purchase-order", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<PurchaseOrder>>(
        `/procurement/purchase-orders/${id}`
      );
      return res.data;
    },
  });

  const { data: warehouses } = useQuery({
    queryKey: ["warehouses-select"],
    queryFn: async () => {
      const { data } = await api.get<PaginatedResponse<{ id: number; name: string; code: string }>>(
        "/inventory/warehouses",
        { params: { per_page: 50 } }
      );
      return data.data;
    },
  });

  useEffect(() => {
    if (po) {
      setLines(po.lines ?? []);
      setEmailTo(po.supplier?.email ?? "");
      setGrnWarehouse(String(po.warehouse_id ?? ""));
      setPaymentTerms(po.payment_terms ?? "");
      setGeneralTermsOverride(po.terms ?? "");
      setDeliveryAddress(po.delivery_address ?? "");
      setExpectedDelivery(po.expected_delivery_date ?? "");
    }
  }, [po]);

  const grandTotal = useMemo(
    () => lines.reduce((sum, line) => sum + (line.quantity ?? 0) * (line.unit_price ?? 0), 0),
    [lines]
  );

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ["purchase-order", id] });
    queryClient.invalidateQueries({ queryKey: ["purchase-orders"] });
    queryClient.invalidateQueries({ queryKey: ["procurement-dashboard"] });
    queryClient.invalidateQueries({ queryKey: ["goods-received-notes"] });
    queryClient.invalidateQueries({ queryKey: ["vendor-bills"] });
  };

  const buildPayload = () => ({
    payment_terms: paymentTerms || null,
    terms: generalTermsOverride || null,
    delivery_address: deliveryAddress || null,
    expected_delivery_date: expectedDelivery || null,
    lines: lines.map((l, i) => ({
      product_id: l.product_id ?? null,
      description: l.description,
      quantity: l.quantity,
      unit: l.unit || "pcs",
      unit_price: l.unit_price,
      line_number: i + 1,
    })),
  });

  const saveMutation = useMutation({
    mutationFn: () => api.put(`/procurement/purchase-orders/${id}`, buildPayload()),
    onSuccess: () => {
      invalidate();
      toast.success("Purchase order saved");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to save PO")),
  });

  const submitMutation = useMutation({
    mutationFn: () => api.post(`/procurement/purchase-orders/${id}/submit`, { comments: "Submitted for approval" }),
    onSuccess: () => { invalidate(); toast.success("Submitted for approval"); },
  });

  const approveMutation = useMutation({
    mutationFn: () =>
      api.post(`/procurement/purchase-orders/${id}/approve`, {
        comments: approveComment,
        approval_level: approveLevel,
      }),
    onSuccess: () => { setApproveOpen(false); invalidate(); toast.success("PO approved"); },
  });

  const rejectMutation = useMutation({
    mutationFn: () =>
      api.post(`/procurement/purchase-orders/${id}/reject`, { comments: approveComment || "Rejected" }),
    onSuccess: () => { invalidate(); toast.success("PO rejected"); },
  });

  const sendMutation = useMutation({
    mutationFn: () => api.post(`/procurement/purchase-orders/${id}/send`),
    onSuccess: () => { invalidate(); toast.success("PO marked as sent"); },
  });

  const emailMutation = useMutation({
    mutationFn: () => api.post(`/procurement/purchase-orders/${id}/email`, { email: emailTo }),
    onSuccess: () => { setEmailOpen(false); invalidate(); toast.success("PO emailed"); },
  });

  const grnMutation = useMutation({
    mutationFn: async () => {
      const { data: res } = await api.post<ApiSuccessResponse<GoodsReceivedNote>>(
        `/procurement/goods-received-notes/from-po/${id}`,
        {
          warehouse_id: Number(grnWarehouse),
          received_date: new Date().toISOString().slice(0, 10),
          notes: grnNotes || undefined,
          items: lines
            .filter((l) => (l.quantity ?? 0) > (l.received_quantity ?? 0))
            .map((l) => ({
              purchase_order_line_id: l.id,
              product_id: l.product_id,
              description: l.description,
              quantity_received: (l.quantity ?? 0) - (l.received_quantity ?? 0),
              quantity_damaged: 0,
              unit: l.unit,
              unit_cost: l.unit_price,
              warehouse_id: Number(grnWarehouse),
            })),
        }
      );
      await api.post(`/procurement/goods-received-notes/${res.data.id}/post`);
      return res.data;
    },
    onSuccess: () => {
      setGrnOpen(false);
      invalidate();
      toast.success("GRN posted — stock updated");
    },
    onError: () => toast.error("GRN failed"),
  });

  const vendorBillMutation = useMutation({
    mutationFn: async (grnId: number) => {
      const { data: res } = await api.post<ApiSuccessResponse<VendorBill>>(
        `/procurement/vendor-bills/from-grn/${grnId}`
      );
      await api.post(`/procurement/vendor-bills/${res.data.id}/post`);
      return res.data;
    },
    onSuccess: () => {
      invalidate();
      toast.success("Vendor bill posted to AP");
    },
    onError: () => toast.error("Vendor bill failed"),
  });

  const deleteMutation = useMutation({
    mutationFn: () => api.delete(`/procurement/purchase-orders/${id}`),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["purchase-orders"] });
      queryClient.invalidateQueries({ queryKey: ["procurement-dashboard"] });
      toast.success("Purchase order deleted");
      router.push("/procurement/purchase-orders");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to delete purchase order")),
  });

  const downloadPdf = async () => {
    const blob = await fetchPurchaseOrderPdfBlob(id, true);
    openPdfBlob(blob, `${po?.po_number}.pdf`);
  };

  if (isLoading || !po) {
    return <div className="flex flex-1 items-center justify-center p-6 text-muted-foreground">Loading PO…</div>;
  }

  const isDraft = po.status === "draft";
  const canReceive = ["approved", "sent", "partial_received"].includes(po.status);
  const canGrn = canReceive && grnWarehouse;
  const canDeletePo =
    isSuperAdmin && !["partial_received", "received", "closed"].includes(po.status);

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title={po.po_number}
        description={`${po.supplier?.name ?? "Supplier"} · Rev ${po.revision_number}`}
      >
        <div className="flex flex-wrap gap-2">
          <PoStatusBadge status={po.status} />
          {isDraft && (
            <>
              <PermissionGate action={ACTION_PERMISSIONS.purchaseOrder.update}>
                <Button variant="outline" onClick={() => saveMutation.mutate()} disabled={saveMutation.isPending}>
                  Save
                </Button>
              </PermissionGate>
              <PermissionGate action={ACTION_PERMISSIONS.purchaseOrder.submit}>
                <Button className="bg-emerald-600 hover:bg-emerald-500" onClick={() => submitMutation.mutate()}>
                  Submit for approval
                </Button>
              </PermissionGate>
            </>
          )}
          {po.status === "pending_approval" && (
            <PermissionGate action={ACTION_PERMISSIONS.purchaseOrder.approve}>
              <Button className="bg-emerald-600 hover:bg-emerald-500" onClick={() => setApproveOpen(true)}>
                Approve / reject
              </Button>
            </PermissionGate>
          )}
          {po.status === "approved" && (
            <PermissionGate action={ACTION_PERMISSIONS.purchaseOrder.send}>
              <Button variant="outline" onClick={() => sendMutation.mutate()}>
                <Send className="mr-2 h-4 w-4" /> Mark sent
              </Button>
            </PermissionGate>
          )}
          {canReceive && (
            <PermissionGate action={ACTION_PERMISSIONS.purchaseOrder.grnPost}>
              <Button variant="outline" onClick={() => setGrnOpen(true)}>
                <Package className="mr-2 h-4 w-4" /> Receive goods (GRN)
              </Button>
            </PermissionGate>
          )}
          <Button variant="outline" onClick={downloadPdf}>
            <Download className="mr-2 h-4 w-4" /> PDF
          </Button>
          <PermissionGate action={ACTION_PERMISSIONS.purchaseOrder.send}>
            <Button variant="outline" onClick={() => setEmailOpen(true)}>
              <Mail className="mr-2 h-4 w-4" /> Email
            </Button>
          </PermissionGate>
          {canDeletePo && (
            <Button variant="destructive" onClick={() => setDeleteOpen(true)}>
              <Trash2 className="mr-2 h-4 w-4" />
              Delete purchase order
            </Button>
          )}
        </div>
      </PageHeader>

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-xs font-medium text-muted-foreground">PO reference</CardTitle>
          </CardHeader>
          <CardContent>
            <div className="font-mono text-lg font-semibold">{po.po_number}</div>
          </CardContent>
        </Card>
        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-xs font-medium text-muted-foreground">Grand total</CardTitle>
          </CardHeader>
          <CardContent>
            <div className="text-lg font-semibold tabular-nums">{formatBdt(isDraft ? grandTotal : po.total_amount)}</div>
          </CardContent>
        </Card>
        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-xs font-medium text-muted-foreground">Expected delivery</CardTitle>
          </CardHeader>
          <CardContent>
            {isDraft ? (
              <Input type="date" value={expectedDelivery} onChange={(e) => setExpectedDelivery(e.target.value)} />
            ) : (
              <div className="text-lg font-semibold">{po.expected_delivery_date ? formatDate(po.expected_delivery_date) : "—"}</div>
            )}
          </CardContent>
        </Card>
        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-xs font-medium text-muted-foreground">Receiving warehouse</CardTitle>
          </CardHeader>
          <CardContent>
            <div className="text-lg font-semibold">{po.warehouse?.name ?? "—"}</div>
          </CardContent>
        </Card>
      </div>

      {isDraft && (
        <Card>
          <CardHeader>
            <CardTitle className="text-base">Delivery address</CardTitle>
          </CardHeader>
          <CardContent>
            <Textarea
              value={deliveryAddress}
              onChange={(e) => setDeliveryAddress(e.target.value)}
              placeholder="Delivery / site address for this PO"
              rows={2}
            />
          </CardContent>
        </Card>
      )}

      <Tabs value={tab} onValueChange={setTab}>
        <TabsList>
          <TabsTrigger value="lines">Line items</TabsTrigger>
          <TabsTrigger value="terms">Terms</TabsTrigger>
          <TabsTrigger value="grn">GRN history</TabsTrigger>
          <TabsTrigger value="bills">Vendor bills</TabsTrigger>
          <TabsTrigger value="approval">Approval</TabsTrigger>
          <TabsTrigger value="pdf">PDF</TabsTrigger>
        </TabsList>

        <TabsContent value="lines" className="space-y-4">
          <PoLineBuilder lines={lines} onChange={setLines} disabled={!isDraft} />
          {!isDraft && lines.some((l) => (l.received_quantity ?? 0) > 0) && (
            <p className="text-sm text-muted-foreground">
              Received quantities:{" "}
              {lines.map((l) => `${l.description}: ${l.received_quantity ?? 0}/${l.quantity}`).join(" · ")}
            </p>
          )}
        </TabsContent>

        <TabsContent value="terms" className="space-y-4">
          <Card>
            <CardHeader>
              <CardTitle className="text-base">Payment terms &amp; conditions</CardTitle>
            </CardHeader>
            <CardContent>
              <Textarea
                value={paymentTerms}
                onChange={(e) => setPaymentTerms(e.target.value)}
                disabled={!isDraft}
                rows={5}
                placeholder="e.g. 50% Advance, 50% Before Delivery"
              />
            </CardContent>
          </Card>
          <Card>
            <CardHeader>
              <CardTitle className="text-base">General terms override (optional)</CardTitle>
            </CardHeader>
            <CardContent className="space-y-2">
              <p className="text-sm text-muted-foreground">
                Leave blank to use default procurement terms from settings. Override only when needed for this PO.
              </p>
              <Textarea
                value={generalTermsOverride}
                onChange={(e) => setGeneralTermsOverride(e.target.value)}
                disabled={!isDraft}
                rows={8}
                placeholder={po.general_terms ?? "Default terms from procurement settings will apply"}
              />
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value="grn" className="space-y-3">
          {po.goods_received_notes?.length ? (
            po.goods_received_notes.map((grn) => (
              <Card key={grn.id}>
                <CardContent className="flex flex-wrap items-center justify-between gap-3 pt-6">
                  <div>
                    <p className="font-mono font-medium">{grn.grn_number}</p>
                    <p className="text-sm text-muted-foreground">
                      {formatDate(grn.received_date)} · {grn.status}
                    </p>
                  </div>
                  <div className="flex gap-2">
                    {!grn.vendor_bill_id && grn.status === "posted" && (
                      <PermissionGate action={ACTION_PERMISSIONS.purchaseOrder.vendorBill}>
                        <Button size="sm" onClick={() => vendorBillMutation.mutate(grn.id)}>
                          Create vendor bill
                        </Button>
                      </PermissionGate>
                    )}
                    {grn.vendor_bill_id && (
                      <Button size="sm" variant="outline" asChild>
                        <Link href={`/procurement/vendor-bills/${grn.vendor_bill_id}`}>View bill</Link>
                      </Button>
                    )}
                  </div>
                </CardContent>
              </Card>
            ))
          ) : (
            <p className="text-sm text-muted-foreground">No GRNs yet.</p>
          )}
        </TabsContent>

        <TabsContent value="bills">
          {po.vendor_bills?.length ? (
            <div className="rounded-lg border">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Bill no.</TableHead>
                    <TableHead>Date</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead className="text-right">Total</TableHead>
                    <TableHead className="text-right">Due</TableHead>
                    <TableHead />
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {po.vendor_bills.map((bill) => (
                    <TableRow key={bill.id}>
                      <TableCell className="font-mono">{bill.bill_number}</TableCell>
                      <TableCell>{formatDate(bill.bill_date)}</TableCell>
                      <TableCell className="capitalize">{bill.status}</TableCell>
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
          ) : (
            <p className="text-sm text-muted-foreground">No vendor bills linked.</p>
          )}
        </TabsContent>

        <TabsContent value="approval">
          <PoApprovalTimeline approvals={po.approvals ?? []} />
        </TabsContent>

        <TabsContent value="pdf">
          <PoPdfPreview poId={id} />
        </TabsContent>
      </Tabs>

      <Dialog open={approveOpen} onOpenChange={setApproveOpen}>
        <DialogContent>
          <DialogHeader><DialogTitle>Approve purchase order</DialogTitle></DialogHeader>
          <div className="space-y-3">
            <div className="space-y-2">
              <Label>Approval level</Label>
              <Select value={approveLevel} onValueChange={setApproveLevel}>
                <SelectTrigger><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value="procurement">Procurement</SelectItem>
                  <SelectItem value="finance">Finance</SelectItem>
                  <SelectItem value="director">Director</SelectItem>
                </SelectContent>
              </Select>
            </div>
            <Textarea value={approveComment} onChange={(e) => setApproveComment(e.target.value)} placeholder="Comments" />
          </div>
          <DialogFooter>
            <Button variant="destructive" onClick={() => rejectMutation.mutate()}>Reject</Button>
            <Button className="bg-emerald-600 hover:bg-emerald-500" onClick={() => approveMutation.mutate()}>Approve</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={grnOpen} onOpenChange={setGrnOpen}>
        <DialogContent>
          <DialogHeader><DialogTitle>Goods received note</DialogTitle></DialogHeader>
          <div className="space-y-3">
            <div className="space-y-2">
              <Label>Warehouse *</Label>
              <Select value={grnWarehouse} onValueChange={setGrnWarehouse}>
                <SelectTrigger><SelectValue placeholder="Select warehouse" /></SelectTrigger>
                <SelectContent>
                  {warehouses?.map((w) => (
                    <SelectItem key={w.id} value={String(w.id)}>
                      {w.code} — {w.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <Textarea value={grnNotes} onChange={(e) => setGrnNotes(e.target.value)} placeholder="Inspection notes" rows={3} />
            <p className="text-sm text-muted-foreground">
              Full remaining quantities will be received. Stock movements and batches are created on post.
            </p>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setGrnOpen(false)}>Cancel</Button>
            <Button className="bg-emerald-600 hover:bg-emerald-500" disabled={!canGrn || grnMutation.isPending} onClick={() => grnMutation.mutate()}>
              Post GRN
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={emailOpen} onOpenChange={setEmailOpen}>
        <DialogContent>
          <DialogHeader><DialogTitle>Email PO to supplier</DialogTitle></DialogHeader>
          <Input type="email" value={emailTo} onChange={(e) => setEmailTo(e.target.value)} />
          <DialogFooter>
            <Button variant="outline" onClick={() => setEmailOpen(false)}>Cancel</Button>
            <Button className="bg-emerald-600 hover:bg-emerald-500" onClick={() => emailMutation.mutate()}>Send</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={deleteOpen} onOpenChange={setDeleteOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Delete purchase order</DialogTitle>
          </DialogHeader>
          <div className="space-y-2 text-sm">
            <p>
              Purchase Order:
              <span className="ml-2 font-mono font-semibold">{po.po_number}</span>
            </p>
            <p className="text-muted-foreground">This action cannot be undone.</p>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setDeleteOpen(false)}>
              Cancel
            </Button>
            <Button
              variant="destructive"
              disabled={deleteMutation.isPending}
              onClick={() => deleteMutation.mutate()}
            >
              {deleteMutation.isPending ? "Deleting…" : "Delete"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
