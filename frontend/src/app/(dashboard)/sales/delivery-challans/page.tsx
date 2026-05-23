"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useState } from "react";
import { Download, Plus, Truck } from "lucide-react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
import { PaginationBar } from "@/components/shared/pagination-bar";
import { SearchInput } from "@/components/shared/search-input";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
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
import { Textarea } from "@/components/ui/textarea";
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { fetchChallanPdfBlob, openPdfBlob } from "@/lib/invoice-api";
import { formatDate } from "@/lib/format";
import type { PaginatedResponse } from "@/types/api";
import type { Customer } from "@/types/crm";
import type { DeliveryChallan, DeliveryChallanLine, DeliveryChallanStatus } from "@/types/invoices";

const statusVariant: Record<DeliveryChallanStatus, "default" | "secondary" | "outline" | "destructive"> = {
  draft: "secondary",
  dispatched: "outline",
  delivered: "default",
  cancelled: "destructive",
};

export default function DeliveryChallansPage() {
  const queryClient = useQueryClient();
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("all");
  const [page, setPage] = useState(1);
  const [createOpen, setCreateOpen] = useState(false);
  const [customerId, setCustomerId] = useState("");
  const [vehicleNo, setVehicleNo] = useState("");
  const [driverName, setDriverName] = useState("");
  const [deliveryAddress, setDeliveryAddress] = useState("");
  const [lines, setLines] = useState<DeliveryChallanLine[]>([
    { description: "Solar PV modules", quantity: 1, unit: "set" },
  ]);

  const { data, isLoading } = useQuery({
    queryKey: ["delivery-challans", search, status, page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<DeliveryChallan>>(
        "/sales/delivery-challans",
        {
          params: {
            search: search || undefined,
            status: status === "all" ? undefined : status,
            page,
            per_page: 20,
          },
        }
      );
      return res;
    },
  });

  const { data: customers } = useQuery({
    queryKey: ["customers-select"],
    queryFn: async () => {
      const { data } = await api.get<PaginatedResponse<Customer>>("/sales/customers", {
        params: { per_page: 100 },
      });
      return data.data;
    },
  });

  const createMutation = useMutation({
    mutationFn: async () => {
      const today = new Date().toISOString().slice(0, 10);
      await api.post("/sales/delivery-challans", {
        customer_id: Number(customerId),
        challan_date: today,
        vehicle_no: vehicleNo || undefined,
        driver_name: driverName || undefined,
        delivery_address: deliveryAddress || undefined,
        lines,
      });
    },
    onSuccess: () => {
      setCreateOpen(false);
      queryClient.invalidateQueries({ queryKey: ["delivery-challans"] });
      toast.success("Delivery challan created");
    },
    onError: () => toast.error("Failed to create challan"),
  });

  const dispatchMutation = useMutation({
    mutationFn: (id: number) => api.post(`/sales/delivery-challans/${id}/dispatch`),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["delivery-challans"] });
      toast.success("Challan dispatched");
    },
  });

  const deliverMutation = useMutation({
    mutationFn: (id: number) =>
      api.post(`/sales/delivery-challans/${id}/deliver`, {
        received_by_name: "Site engineer",
        signature_notes: "Material received in good condition",
      }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["delivery-challans"] });
      toast.success("Delivery confirmed");
    },
  });

  const downloadPdf = async (challan: DeliveryChallan) => {
    const blob = await fetchChallanPdfBlob(challan.id);
    openPdfBlob(blob, `${challan.challan_number}.pdf`);
  };

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Delivery challans"
        description="Material dispatch tracking linked to invoices and projects"
      >
        <PermissionGate action={ACTION_PERMISSIONS.deliveryChallan.create}>
          <Button
            className="bg-emerald-600 hover:bg-emerald-500"
            onClick={() => setCreateOpen(true)}
          >
            <Plus className="mr-2 h-4 w-4" />
            New challan
          </Button>
        </PermissionGate>
      </PageHeader>

      <div className="flex flex-wrap items-center gap-3">
        <SearchInput value={search} onChange={setSearch} placeholder="Search challans…" />
        <Select value={status} onValueChange={(v) => { setStatus(v); setPage(1); }}>
          <SelectTrigger className="w-40">
            <SelectValue placeholder="Status" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All statuses</SelectItem>
            {(["draft", "dispatched", "delivered", "cancelled"] as DeliveryChallanStatus[]).map(
              (s) => (
                <SelectItem key={s} value={s}>
                  {s}
                </SelectItem>
              )
            )}
          </SelectContent>
        </Select>
      </div>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Challan no.</TableHead>
              <TableHead>Customer</TableHead>
              <TableHead>Date</TableHead>
              <TableHead>Status</TableHead>
              <TableHead>Vehicle</TableHead>
              <TableHead>Invoice</TableHead>
              <TableHead />
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={7} className="text-center text-muted-foreground">
                  Loading…
                </TableCell>
              </TableRow>
            )}
            {data?.data?.map((ch) => (
              <TableRow key={ch.id}>
                <TableCell className="font-mono text-sm">{ch.challan_number}</TableCell>
                <TableCell>{ch.customer?.name ?? "—"}</TableCell>
                <TableCell>{formatDate(ch.challan_date)}</TableCell>
                <TableCell>
                  <Badge variant={statusVariant[ch.status]} className="capitalize">
                    {ch.status}
                  </Badge>
                </TableCell>
                <TableCell>{ch.vehicle_no ?? "—"}</TableCell>
                <TableCell>
                  {ch.invoice_id ? (
                    <Link href={`/sales/invoices/${ch.invoice_id}`} className="text-emerald-600 hover:underline">
                      Linked
                    </Link>
                  ) : (
                    "—"
                  )}
                </TableCell>
                <TableCell className="text-right space-x-1">
                  <Button variant="ghost" size="sm" onClick={() => downloadPdf(ch)}>
                    <Download className="h-4 w-4" />
                  </Button>
                  {ch.status === "draft" && (
                    <PermissionGate action={ACTION_PERMISSIONS.deliveryChallan.dispatch}>
                      <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => dispatchMutation.mutate(ch.id)}
                      >
                        <Truck className="mr-1 h-4 w-4" />
                        Dispatch
                      </Button>
                    </PermissionGate>
                  )}
                  {ch.status === "dispatched" && (
                    <PermissionGate action={ACTION_PERMISSIONS.deliveryChallan.deliver}>
                      <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => deliverMutation.mutate(ch.id)}
                      >
                        Confirm delivery
                      </Button>
                    </PermissionGate>
                  )}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      {data?.meta && <PaginationBar meta={data.meta} onPageChange={setPage} />}

      <Dialog open={createOpen} onOpenChange={setCreateOpen}>
        <DialogContent className="max-w-lg">
          <DialogHeader>
            <DialogTitle>New delivery challan</DialogTitle>
          </DialogHeader>
          <div className="space-y-4">
            <div className="space-y-2">
              <Label>Customer *</Label>
              <Select value={customerId} onValueChange={setCustomerId}>
                <SelectTrigger>
                  <SelectValue placeholder="Select customer" />
                </SelectTrigger>
                <SelectContent>
                  {customers?.map((c) => (
                    <SelectItem key={c.id} value={String(c.id)}>
                      {c.code} — {c.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div className="space-y-2">
                <Label>Vehicle no.</Label>
                <Input value={vehicleNo} onChange={(e) => setVehicleNo(e.target.value)} />
              </div>
              <div className="space-y-2">
                <Label>Driver</Label>
                <Input value={driverName} onChange={(e) => setDriverName(e.target.value)} />
              </div>
            </div>
            <div className="space-y-2">
              <Label>Delivery address</Label>
              <Textarea
                value={deliveryAddress}
                onChange={(e) => setDeliveryAddress(e.target.value)}
                rows={2}
              />
            </div>
            <div className="space-y-2">
              <Label>Material line</Label>
              <Input
                value={lines[0]?.description ?? ""}
                onChange={(e) =>
                  setLines([{ ...lines[0], description: e.target.value, quantity: 1, unit: "set" }])
                }
                placeholder="Item description"
              />
            </div>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setCreateOpen(false)}>
              Cancel
            </Button>
            <Button
              className="bg-emerald-600 hover:bg-emerald-500"
              disabled={!customerId || createMutation.isPending}
              onClick={() => createMutation.mutate()}
            >
              Create challan
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
