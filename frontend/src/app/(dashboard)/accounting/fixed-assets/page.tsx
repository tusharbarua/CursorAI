"use client";

import Link from "next/link";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";
import { BdtCurrencyField } from "@/components/accounting/bdt-currency-field";
import { PageHeader } from "@/components/shared/page-header";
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
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { Textarea } from "@/components/ui/textarea";
import api from "@/lib/api";
import { formatBdtLabel } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";

interface FixedAssetRow {
  id: number;
  asset_code: string;
  name: string;
  category?: string | null;
  acquisition_cost: number;
  accumulated_depreciation: number;
  book_value: number;
  status: string;
  currency: string;
  depreciation_posting?: string;
}

const emptyCreateForm = {
  asset_code: "",
  name: "",
  category: "",
  acquisition_date: "",
  acquisition_cost: "",
  useful_life_months: "",
  location: "",
  notes: "",
};

export default function FixedAssetsPage() {
  const queryClient = useQueryClient();
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState(emptyCreateForm);

  const { data = [], isLoading } = useQuery({
    queryKey: ["accounting-fixed-assets"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<FixedAssetRow[]>>("/accounting/fixed-assets");
      return data.data;
    },
  });

  const create = useMutation({
    mutationFn: async () => {
      const { data } = await api.post("/accounting/fixed-assets", {
        asset_code: form.asset_code,
        name: form.name,
        category: form.category || undefined,
        acquisition_date: form.acquisition_date || undefined,
        acquisition_cost: form.acquisition_cost ? Number(form.acquisition_cost) : undefined,
        useful_life_months: form.useful_life_months ? Number(form.useful_life_months) : undefined,
        location: form.location || undefined,
        notes: form.notes || undefined,
      });
      return data;
    },
    onSuccess: () => {
      toast.success("Fixed asset created");
      setForm(emptyCreateForm);
      setOpen(false);
      queryClient.invalidateQueries({ queryKey: ["accounting-fixed-assets"] });
    },
    onError: () => toast.error("Failed to create fixed asset"),
  });

  return (
    <div className="flex flex-1 flex-col gap-4 p-4 sm:p-6">
      <PageHeader
        title="Fixed Assets"
        description="Asset register — depreciation journal posting is deferred (BDT only)"
      >
        <div className="flex gap-2">
          <Button type="button" onClick={() => setOpen(true)}>
            <Plus className="mr-2 h-4 w-4" />
            New asset
          </Button>
          <Button variant="outline" asChild>
            <Link href="/accounting">Back</Link>
          </Button>
        </div>
      </PageHeader>

      {isLoading ? (
        <p className="text-sm text-muted-foreground">Loading assets…</p>
      ) : (
        <div className="overflow-x-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Code</TableHead>
                <TableHead>Name</TableHead>
                <TableHead>Category</TableHead>
                <TableHead className="text-right">Cost</TableHead>
                <TableHead className="text-right">Accum. Dep.</TableHead>
                <TableHead className="text-right">Book Value</TableHead>
                <TableHead>Status</TableHead>
                <TableHead />
              </TableRow>
            </TableHeader>
            <TableBody>
              {data.length === 0 ? (
                <TableRow>
                  <TableCell colSpan={8} className="text-muted-foreground">
                    No fixed assets registered yet.
                  </TableCell>
                </TableRow>
              ) : (
                data.map((row) => (
                  <TableRow key={row.id}>
                    <TableCell className="tabular-nums">
                      <Link
                        href={`/accounting/fixed-assets/${row.id}`}
                        className="text-primary underline-offset-2 hover:underline"
                      >
                        {row.asset_code}
                      </Link>
                    </TableCell>
                    <TableCell>{row.name}</TableCell>
                    <TableCell>{row.category || "—"}</TableCell>
                    <TableCell className="text-right tabular-nums">
                      {formatBdtLabel(row.acquisition_cost)}
                    </TableCell>
                    <TableCell className="text-right tabular-nums">
                      {formatBdtLabel(row.accumulated_depreciation)}
                    </TableCell>
                    <TableCell className="text-right tabular-nums">
                      {formatBdtLabel(row.book_value)}
                    </TableCell>
                    <TableCell>
                      <div className="flex flex-wrap items-center gap-2">
                        <span>{row.status}</span>
                        <Badge variant="secondary">Depreciation deferred</Badge>
                      </div>
                    </TableCell>
                    <TableCell className="text-right">
                      <Button variant="outline" size="sm" asChild>
                        <Link href={`/accounting/fixed-assets/${row.id}`}>Open</Link>
                      </Button>
                    </TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        </div>
      )}

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent className="max-w-lg">
          <DialogHeader>
            <DialogTitle>Create fixed asset</DialogTitle>
          </DialogHeader>
          <div className="grid gap-3 sm:grid-cols-2">
            <div className="space-y-1">
              <Label>Asset code</Label>
              <Input
                value={form.asset_code}
                onChange={(e) => setForm((current) => ({ ...current, asset_code: e.target.value }))}
              />
            </div>
            <div className="space-y-1">
              <Label>Name</Label>
              <Input
                value={form.name}
                onChange={(e) => setForm((current) => ({ ...current, name: e.target.value }))}
              />
            </div>
            <div className="space-y-1">
              <Label>Category</Label>
              <Input
                value={form.category}
                onChange={(e) => setForm((current) => ({ ...current, category: e.target.value }))}
              />
            </div>
            <div className="space-y-1">
              <Label>Acquisition date</Label>
              <Input
                type="date"
                value={form.acquisition_date}
                onChange={(e) =>
                  setForm((current) => ({ ...current, acquisition_date: e.target.value }))
                }
              />
            </div>
            <div className="space-y-1">
              <Label>Acquisition cost (BDT)</Label>
              <Input
                type="number"
                min="0"
                step="0.01"
                value={form.acquisition_cost}
                onChange={(e) =>
                  setForm((current) => ({ ...current, acquisition_cost: e.target.value }))
                }
              />
            </div>
            <div className="space-y-1">
              <Label>Useful life (months)</Label>
              <Input
                type="number"
                min="1"
                value={form.useful_life_months}
                onChange={(e) =>
                  setForm((current) => ({ ...current, useful_life_months: e.target.value }))
                }
              />
            </div>
            <div className="space-y-1 sm:col-span-2">
              <Label>Location</Label>
              <Input
                value={form.location}
                onChange={(e) => setForm((current) => ({ ...current, location: e.target.value }))}
              />
            </div>
            <BdtCurrencyField className="sm:col-span-2" />
            <div className="space-y-1 sm:col-span-2">
              <Label>Notes</Label>
              <Textarea
                value={form.notes}
                onChange={(e) => setForm((current) => ({ ...current, notes: e.target.value }))}
                rows={3}
              />
            </div>
          </div>
          <DialogFooter>
            <Button variant="outline" type="button" onClick={() => setOpen(false)}>
              Cancel
            </Button>
            <Button
              type="button"
              onClick={() => create.mutate()}
              disabled={!form.asset_code || !form.name || create.isPending}
            >
              Create asset
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
