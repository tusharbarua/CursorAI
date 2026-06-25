"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Calculator, Plus, Save } from "lucide-react";
import { useEffect, useMemo, useState } from "react";
import { toast } from "sonner";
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
import { getApiErrorMessage } from "@/lib/api-error";
import api from "@/lib/api";
import { formatBdt } from "@/lib/format";
import { buildCostingPreviewFromLines } from "@/lib/quotation-costing-preview";
import { fetchQuotationProducts } from "@/lib/quotation-products-api";
import type { ApiSuccessResponse } from "@/types/api";
import type { Product } from "@/types/inventory";
import type { QuotationLine } from "@/types/quotations";
import type { QuotationCosting, QuotationCostingLine } from "@/types/quotation-costing";

interface ProjectCostingPanelProps {
  quotationId: number;
  quotationValue: number;
  previewLines?: QuotationLine[];
  livePreview?: boolean;
}

function lineTotal(quantity: number, unitCost: number): number {
  return Math.round(quantity * unitCost * 100) / 100;
}

function recalcLines(lines: QuotationCostingLine[]): QuotationCostingLine[] {
  return lines.map((line) => ({
    ...line,
    total_cost: lineTotal(line.quantity, line.unit_cost),
  }));
}

function emptyManualLine(sortOrder: number): QuotationCostingLine {
  return {
    item_name: "",
    quantity: 1,
    unit: "pcs",
    unit_cost: 0,
    total_cost: 0,
    source: "manual",
    sort_order: sortOrder,
  };
}

export function ProjectCostingPanel({
  quotationId,
  quotationValue,
  previewLines,
  livePreview = false,
}: ProjectCostingPanelProps) {
  const queryClient = useQueryClient();
  const [open, setOpen] = useState(false);
  const [lines, setLines] = useState<QuotationCostingLine[]>([]);

  const { data: costing, isLoading } = useQuery({
    queryKey: ["quotation-costing", quotationId],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<QuotationCosting>>(
        `/sales/quotations/${quotationId}/costing`
      );
      return res.data;
    },
  });

  const { data: products = [] } = useQuery({
    queryKey: ["quotation-products", "costing-preview"],
    queryFn: () => fetchQuotationProducts({ per_page: 200 }),
    enabled: livePreview,
    staleTime: 60_000,
  });

  const livePreviewTotals = useMemo(() => {
    if (!livePreview || previewLines == null) return null;
    return buildCostingPreviewFromLines(previewLines, quotationValue, products);
  }, [livePreview, previewLines, quotationValue, products]);

  const savedCostingSummary = useMemo(() => {
    if (!costing || costing.is_draft) return null;
    return {
      totalCost: costing.total_cost,
      profit: costing.profit ?? quotationValue - costing.total_cost,
      profitMarginPercent:
        costing.profit_margin_percent ??
        (quotationValue > 0
          ? ((quotationValue - costing.total_cost) / quotationValue) * 100
          : 0),
    };
  }, [costing, quotationValue]);

  useEffect(() => {
    if (costing?.lines) {
      setLines(recalcLines(costing.lines));
    }
  }, [costing]);

  const totalCost = useMemo(
    () => lines.reduce((sum, line) => sum + lineTotal(line.quantity, line.unit_cost), 0),
    [lines]
  );

  const profit = quotationValue - totalCost;
  const profitMargin = quotationValue > 0 ? (profit / quotationValue) * 100 : 0;

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload = {
        lines: lines
          .filter((line) => line.item_name.trim() !== "")
          .map((line) => ({
            item_name: line.item_name.trim(),
            quantity: line.quantity,
            unit: line.unit || "pcs",
            unit_cost: line.unit_cost,
            quotation_line_id: line.quotation_line_id ?? null,
            source: line.source ?? "manual",
          })),
      };

      const { data: res } = await api.put<ApiSuccessResponse<QuotationCosting>>(
        `/sales/quotations/${quotationId}/costing`,
        payload
      );
      return res.data;
    },
    onSuccess: (data) => {
      queryClient.setQueryData(["quotation-costing", quotationId], data);
      queryClient.invalidateQueries({ queryKey: ["quotations"] });
      queryClient.invalidateQueries({ queryKey: ["quotation", quotationId] });
      queryClient.invalidateQueries({ queryKey: ["projects"] });
      toast.success("Project costing saved");
      setOpen(false);
    },
    onError: (error) => toast.error(getApiErrorMessage(error)),
  });

  const updateLine = (index: number, patch: Partial<QuotationCostingLine>) => {
    setLines((current) =>
      recalcLines(
        current.map((line, i) => (i === index ? { ...line, ...patch } : line))
      )
    );
  };

  const addRow = () => {
    setLines((current) => [...current, emptyManualLine(current.length + 1)]);
  };

  const removeRow = (index: number) => {
    setLines((current) => recalcLines(current.filter((_, i) => i !== index)));
  };

  const summaryTotalCost = savedCostingSummary
    ? savedCostingSummary.totalCost
    : livePreviewTotals
      ? livePreviewTotals.totalCost
      : costing && !costing.is_draft
        ? costing.total_cost
        : totalCost;
  const summaryProfit = savedCostingSummary
    ? savedCostingSummary.profit
    : livePreviewTotals
      ? livePreviewTotals.profit
      : quotationValue - summaryTotalCost;
  const summaryMargin = savedCostingSummary
    ? savedCostingSummary.profitMarginPercent
    : livePreviewTotals
      ? livePreviewTotals.profitMarginPercent
      : quotationValue > 0
        ? (summaryProfit / quotationValue) * 100
        : 0;

  return (
    <>
      <Card className="border-slate-200/80">
        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
          <div>
            <CardTitle className="text-base">Project Costing</CardTitle>
            <p className="mt-1 text-xs text-muted-foreground">
              Internal profitability analysis. Not shown on customer PDFs.
            </p>
          </div>
          <Button variant="outline" size="sm" onClick={() => setOpen(true)} disabled={isLoading}>
            <Calculator className="mr-2 h-4 w-4" />
            View / Edit Costing
          </Button>
        </CardHeader>
        <CardContent className="grid gap-3 sm:grid-cols-4">
          <div>
            <p className="text-xs text-muted-foreground">Quotation value</p>
            <p className="font-semibold">{formatBdt(quotationValue)}</p>
          </div>
          <div>
            <p className="text-xs text-muted-foreground">Total project cost</p>
            <p className="font-semibold">{formatBdt(open ? totalCost : summaryTotalCost)}</p>
          </div>
          <div>
            <p className="text-xs text-muted-foreground">Profit</p>
            <p className={`font-semibold ${summaryProfit >= 0 ? "text-emerald-700" : "text-red-600"}`}>
              {formatBdt(open ? profit : summaryProfit)}
            </p>
          </div>
          <div>
            <p className="text-xs text-muted-foreground">Profit margin</p>
            <p className="font-semibold">{(open ? profitMargin : summaryMargin).toFixed(2)}%</p>
          </div>
        </CardContent>
      </Card>

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent className="flex max-h-[90vh] max-w-5xl flex-col overflow-hidden">
          <DialogHeader>
            <DialogTitle>Project Costing</DialogTitle>
          </DialogHeader>

          <div className="min-h-0 flex-1 overflow-auto rounded-md border">
            <table className="w-full min-w-[760px] text-sm">
              <thead className="sticky top-0 z-10 bg-muted/80 backdrop-blur">
                <tr className="border-b text-left text-xs uppercase tracking-wide text-muted-foreground">
                  <th className="px-3 py-2 w-12">SN</th>
                  <th className="px-3 py-2">Item</th>
                  <th className="px-3 py-2 w-24">Qty</th>
                  <th className="px-3 py-2 w-24">Unit</th>
                  <th className="px-3 py-2 w-36">Unit Cost</th>
                  <th className="px-3 py-2 w-36 text-right">Total Cost</th>
                  <th className="px-3 py-2 w-16" />
                </tr>
              </thead>
              <tbody>
                {lines.map((line, index) => (
                  <tr key={`${line.id ?? "new"}-${index}`} className="border-b align-top">
                    <td className="px-3 py-2 text-muted-foreground">{index + 1}</td>
                    <td className="px-3 py-2">
                      <Input
                        value={line.item_name}
                        onChange={(e) => updateLine(index, { item_name: e.target.value })}
                        placeholder="Item name"
                      />
                    </td>
                    <td className="px-3 py-2">
                      <Input
                        type="number"
                        min={0}
                        step="0.01"
                        value={line.quantity}
                        onChange={(e) => updateLine(index, { quantity: Number(e.target.value) || 0 })}
                      />
                    </td>
                    <td className="px-3 py-2">
                      <Input
                        value={line.unit}
                        onChange={(e) => updateLine(index, { unit: e.target.value })}
                      />
                    </td>
                    <td className="px-3 py-2">
                      <Input
                        type="number"
                        min={0}
                        step="0.01"
                        value={line.unit_cost}
                        onChange={(e) => updateLine(index, { unit_cost: Number(e.target.value) || 0 })}
                      />
                    </td>
                    <td className="px-3 py-2 text-right font-medium">
                      {formatBdt(lineTotal(line.quantity, line.unit_cost))}
                    </td>
                    <td className="px-3 py-2">
                      {line.source === "manual" && (
                        <Button variant="ghost" size="sm" onClick={() => removeRow(index)}>
                          Remove
                        </Button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <div className="flex items-center justify-between gap-3">
            <Button type="button" variant="outline" size="sm" onClick={addRow}>
              <Plus className="mr-2 h-4 w-4" />
              Add Row
            </Button>
            <div className="grid gap-1 text-right text-sm">
              <div>
                <span className="text-muted-foreground">Total Project Cost: </span>
                <span className="font-semibold">{formatBdt(totalCost)}</span>
              </div>
            </div>
          </div>

          <div className="grid gap-3 rounded-lg border bg-muted/20 p-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
              <Label className="text-xs text-muted-foreground">Quotation Value</Label>
              <p className="text-lg font-semibold">{formatBdt(quotationValue)}</p>
            </div>
            <div>
              <Label className="text-xs text-muted-foreground">Total Cost</Label>
              <p className="text-lg font-semibold">{formatBdt(totalCost)}</p>
            </div>
            <div>
              <Label className="text-xs text-muted-foreground">Profit</Label>
              <p className={`text-lg font-semibold ${profit >= 0 ? "text-emerald-700" : "text-red-600"}`}>
                {formatBdt(profit)}
              </p>
            </div>
            <div>
              <Label className="text-xs text-muted-foreground">Profit Margin</Label>
              <p className="text-lg font-semibold">{profitMargin.toFixed(2)}%</p>
            </div>
          </div>

          <DialogFooter className="gap-2 sm:justify-between">
            <p className="text-xs text-muted-foreground">
              {costing?.updated_at
                ? `Last saved ${new Date(costing.updated_at).toLocaleString()}`
                : "Not saved yet"}
            </p>
            <Button onClick={() => saveMutation.mutate()} disabled={saveMutation.isPending || lines.length === 0}>
              <Save className="mr-2 h-4 w-4" />
              Save Costing
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
