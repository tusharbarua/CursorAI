"use client";

import Link from "next/link";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useParams } from "next/navigation";
import { useEffect, useState } from "react";
import { toast } from "sonner";
import { BdtCurrencyField } from "@/components/accounting/bdt-currency-field";
import { PageHeader } from "@/components/shared/page-header";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import api from "@/lib/api";
import { formatBdtLabel } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";

interface FixedAssetDetail {
  id: number;
  asset_code: string;
  name: string;
  category?: string | null;
  acquisition_date?: string | null;
  in_service_date?: string | null;
  acquisition_cost: number;
  salvage_value?: number | null;
  useful_life_months?: number | null;
  depreciation_method?: string | null;
  accumulated_depreciation: number;
  book_value: number;
  location?: string | null;
  notes?: string | null;
  status: string;
  currency: string;
  depreciation_posting?: string;
  disposal_date?: string | null;
  disposal_proceeds?: number | null;
  disposal_gain_loss?: number | null;
  asset_account?: { id: number; code: string; name: string } | null;
}

export default function FixedAssetDetailPage() {
  const params = useParams<{ id: string }>();
  const assetId = Number(params.id);
  const queryClient = useQueryClient();
  const [form, setForm] = useState({
    name: "",
    category: "",
    acquisition_date: "",
    acquisition_cost: "",
    useful_life_months: "",
    location: "",
    notes: "",
  });
  const [activateDate, setActivateDate] = useState(new Date().toISOString().slice(0, 10));
  const [disposeForm, setDisposeForm] = useState({
    disposal_date: new Date().toISOString().slice(0, 10),
    disposal_proceeds: "",
    disposal_notes: "",
  });

  const { data: asset, isLoading } = useQuery({
    queryKey: ["accounting-fixed-asset", assetId],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<FixedAssetDetail>>(
        `/accounting/fixed-assets/${assetId}`
      );
      return data.data;
    },
    enabled: Number.isFinite(assetId),
  });

  useEffect(() => {
    if (!asset) return;
    setForm({
      name: asset.name,
      category: asset.category ?? "",
      acquisition_date: asset.acquisition_date ?? "",
      acquisition_cost: String(asset.acquisition_cost ?? ""),
      useful_life_months: asset.useful_life_months ? String(asset.useful_life_months) : "",
      location: asset.location ?? "",
      notes: asset.notes ?? "",
    });
  }, [asset]);

  const update = useMutation({
    mutationFn: async () => {
      const { data } = await api.put(`/accounting/fixed-assets/${assetId}`, {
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
      toast.success("Asset updated");
      queryClient.invalidateQueries({ queryKey: ["accounting-fixed-asset", assetId] });
      queryClient.invalidateQueries({ queryKey: ["accounting-fixed-assets"] });
    },
    onError: () => toast.error("Failed to update asset"),
  });

  const activate = useMutation({
    mutationFn: async () => {
      const { data } = await api.post(`/accounting/fixed-assets/${assetId}/activate`, {
        in_service_date: activateDate,
      });
      return data;
    },
    onSuccess: () => {
      toast.success("Asset placed in service");
      queryClient.invalidateQueries({ queryKey: ["accounting-fixed-asset", assetId] });
      queryClient.invalidateQueries({ queryKey: ["accounting-fixed-assets"] });
    },
    onError: () => toast.error("Failed to activate asset"),
  });

  const dispose = useMutation({
    mutationFn: async () => {
      const { data } = await api.post(`/accounting/fixed-assets/${assetId}/dispose`, {
        disposal_date: disposeForm.disposal_date,
        disposal_proceeds: disposeForm.disposal_proceeds
          ? Number(disposeForm.disposal_proceeds)
          : undefined,
        disposal_notes: disposeForm.disposal_notes || undefined,
      });
      return data;
    },
    onSuccess: () => {
      toast.success("Asset disposed");
      queryClient.invalidateQueries({ queryKey: ["accounting-fixed-asset", assetId] });
      queryClient.invalidateQueries({ queryKey: ["accounting-fixed-assets"] });
    },
    onError: () => toast.error("Failed to dispose asset"),
  });

  if (isLoading || !asset) {
    return (
      <div className="p-6 text-sm text-muted-foreground">
        {isLoading ? "Loading asset…" : "Asset not found."}
      </div>
    );
  }

  const isDraft = asset.status === "draft";
  const isDisposed = asset.status === "disposed";

  return (
    <div className="flex flex-1 flex-col gap-6 p-4 sm:p-6">
      <PageHeader
        title={asset.name}
        description={`${asset.asset_code} · ${asset.status}`}
      >
        <div className="flex flex-wrap gap-2">
          <Badge variant="secondary">Depreciation posting deferred</Badge>
          <Button variant="outline" asChild>
            <Link href="/accounting/fixed-assets">Back</Link>
          </Button>
        </div>
      </PageHeader>

      <div className="grid gap-4 rounded-lg border p-4 sm:grid-cols-0 lg:grid-cols-3">
        <div>
          <p className="text-xs text-muted-foreground">Book value</p>
          <p className="text-lg font-semibold tabular-nums">{formatBdtLabel(asset.book_value)}</p>
        </div>
        <div>
          <p className="text-xs text-muted-foreground">Acquisition cost</p>
          <p className="text-lg font-semibold tabular-nums">
            {formatBdtLabel(asset.acquisition_cost)}
          </p>
        </div>
        <div>
          <p className="text-xs text-muted-foreground">Accumulated depreciation</p>
          <p className="text-lg font-semibold tabular-nums">
            {formatBdtLabel(asset.accumulated_depreciation)}
          </p>
        </div>
      </div>

      <section className="space-y-3 rounded-lg border p-4">
        <h2 className="text-sm font-semibold">Asset details</h2>
        <div className="grid gap-3 sm:grid-cols-2">
          <div className="space-y-1">
            <Label>Name</Label>
            <Input
              value={form.name}
              disabled={isDisposed}
              onChange={(e) => setForm((current) => ({ ...current, name: e.target.value }))}
            />
          </div>
          <div className="space-y-1">
            <Label>Category</Label>
            <Input
              value={form.category}
              disabled={isDisposed}
              onChange={(e) => setForm((current) => ({ ...current, category: e.target.value }))}
            />
          </div>
          <div className="space-y-1">
            <Label>Acquisition date</Label>
            <Input
              type="date"
              value={form.acquisition_date}
              disabled={!isDraft}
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
              disabled={!isDraft}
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
              disabled={isDisposed}
              onChange={(e) =>
                setForm((current) => ({ ...current, useful_life_months: e.target.value }))
              }
            />
          </div>
          <div className="space-y-1">
            <Label>Location</Label>
            <Input
              value={form.location}
              disabled={isDisposed}
              onChange={(e) => setForm((current) => ({ ...current, location: e.target.value }))}
            />
          </div>
          <BdtCurrencyField className="sm:col-span-2" />
          <div className="space-y-1 sm:col-span-2">
            <Label>Notes</Label>
            <Textarea
              value={form.notes}
              disabled={isDisposed}
              onChange={(e) => setForm((current) => ({ ...current, notes: e.target.value }))}
              rows={3}
            />
          </div>
        </div>
        {!isDisposed ? (
          <Button type="button" onClick={() => update.mutate()} disabled={update.isPending}>
            Save changes
          </Button>
        ) : null}
      </section>

      {isDraft ? (
        <section className="space-y-3 rounded-lg border p-4">
          <h2 className="text-sm font-semibold">Place in service</h2>
          <div className="flex flex-wrap items-end gap-3">
            <div className="space-y-1">
              <Label>In-service date</Label>
              <Input
                type="date"
                value={activateDate}
                onChange={(e) => setActivateDate(e.target.value)}
              />
            </div>
            <Button type="button" onClick={() => activate.mutate()} disabled={activate.isPending}>
              Activate asset
            </Button>
          </div>
          <p className="text-xs text-muted-foreground">
            Automated depreciation journals remain deferred after activation.
          </p>
        </section>
      ) : null}

      {!isDisposed && asset.status === "active" ? (
        <section className="space-y-3 rounded-lg border p-4">
          <h2 className="text-sm font-semibold">Dispose asset</h2>
          <div className="grid gap-3 sm:grid-cols-3">
            <div className="space-y-1">
              <Label>Disposal date</Label>
              <Input
                type="date"
                value={disposeForm.disposal_date}
                onChange={(e) =>
                  setDisposeForm((current) => ({ ...current, disposal_date: e.target.value }))
                }
              />
            </div>
            <div className="space-y-1">
              <Label>Proceeds (BDT)</Label>
              <Input
                type="number"
                min="0"
                step="0.01"
                value={disposeForm.disposal_proceeds}
                onChange={(e) =>
                  setDisposeForm((current) => ({ ...current, disposal_proceeds: e.target.value }))
                }
              />
            </div>
            <div className="space-y-1 sm:col-span-3">
              <Label>Disposal notes</Label>
              <Textarea
                value={disposeForm.disposal_notes}
                onChange={(e) =>
                  setDisposeForm((current) => ({ ...current, disposal_notes: e.target.value }))
                }
                rows={2}
              />
            </div>
          </div>
          <Button
            type="button"
            variant="destructive"
            onClick={() => dispose.mutate()}
            disabled={dispose.isPending}
          >
            Record disposal
          </Button>
        </section>
      ) : null}

      {isDisposed ? (
        <section className="rounded-lg border p-4 text-sm">
          <p>
            Disposed on {asset.disposal_date} · Proceeds{" "}
            {formatBdtLabel(asset.disposal_proceeds ?? 0)} · Gain/Loss{" "}
            {formatBdtLabel(asset.disposal_gain_loss ?? 0)}
          </p>
        </section>
      ) : null}
    </div>
  );
}
