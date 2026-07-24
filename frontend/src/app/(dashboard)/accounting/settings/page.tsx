"use client";

import Link from "next/link";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useState } from "react";
import { toast } from "sonner";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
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
import api from "@/lib/api";
import type { ApiSuccessResponse, ChartOfAccount } from "@/types/api";

interface AccountMappingRow {
  mapping_key: string;
  account_id: number | null;
  account_code?: string | null;
  account_name?: string | null;
  configured: boolean;
  is_required: boolean;
}

interface TaxCodeRow {
  id: number;
  code: string;
  name: string;
  treatment: string;
  rate: number;
}

export default function AccountingSettingsPage() {
  const queryClient = useQueryClient();
  const [taxForm, setTaxForm] = useState({
    code: "",
    name: "",
    treatment: "standard",
    rate: "15",
  });
  const [pendingMappings, setPendingMappings] = useState<Record<string, string>>({});

  const { data: mappings = {} } = useQuery({
    queryKey: ["accounting-mappings"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<Record<string, AccountMappingRow>>>(
        "/accounting/settings/mappings"
      );
      return data.data;
    },
  });

  const { data: accounts = [] } = useQuery({
    queryKey: ["chart-of-accounts-for-mappings"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<ChartOfAccount[]>>(
        "/accounting/chart-of-accounts",
        { params: { flat: 1 } }
      );
      const payload = data.data;
      return Array.isArray(payload) ? payload : [];
    },
  });

  const { data: taxCodes = [] } = useQuery({
    queryKey: ["accounting-tax-codes"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<TaxCodeRow[]>>(
        "/accounting/settings/tax-codes"
      );
      return data.data;
    },
  });

  const saveMapping = useMutation({
    mutationFn: async ({ mappingKey, accountId }: { mappingKey: string; accountId: number }) => {
      const { data } = await api.put("/accounting/settings/mappings", {
        mapping_key: mappingKey,
        chart_of_account_id: accountId,
      });
      return data;
    },
    onSuccess: (_data, vars) => {
      toast.success("Mapping saved");
      setPendingMappings((s) => {
        const next = { ...s };
        delete next[vars.mappingKey];
        return next;
      });
      queryClient.invalidateQueries({ queryKey: ["accounting-mappings"] });
    },
    onError: () => toast.error("Failed to save mapping"),
  });

  const saveTax = useMutation({
    mutationFn: async () => {
      const { data } = await api.post("/accounting/settings/tax-codes", {
        ...taxForm,
        rate: Number(taxForm.rate),
      });
      return data;
    },
    onSuccess: () => {
      toast.success("Tax code saved");
      queryClient.invalidateQueries({ queryKey: ["accounting-tax-codes"] });
    },
    onError: () => toast.error("Failed to save tax code"),
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-4 sm:p-6">
      <PageHeader title="Accounting Settings" description="Default account mappings and tax codes">
        <div className="flex gap-2">
          <Button variant="outline" asChild>
            <Link href="/accounting/settings/financial-years">Financial Years & Periods</Link>
          </Button>
          <Button variant="outline" asChild>
            <Link href="/accounting">Back</Link>
          </Button>
        </div>
      </PageHeader>

      <section className="space-y-3">
        <h2 className="text-sm font-semibold">Account mappings</h2>
        <div className="overflow-x-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Key</TableHead>
                <TableHead>Account</TableHead>
                <TableHead>Required</TableHead>
                <TableHead />
              </TableRow>
            </TableHeader>
            <TableBody>
              {Object.values(mappings).map((row) => {
                const selected =
                  pendingMappings[row.mapping_key] ??
                  (row.account_id != null ? String(row.account_id) : "");
                return (
                  <TableRow key={row.mapping_key}>
                    <TableCell className="font-mono text-xs">{row.mapping_key}</TableCell>
                    <TableCell className="min-w-[240px]">
                      <Select
                        value={selected || undefined}
                        onValueChange={(v) =>
                          setPendingMappings((s) => ({ ...s, [row.mapping_key]: v }))
                        }
                      >
                        <SelectTrigger>
                          <SelectValue
                            placeholder={
                              row.configured
                                ? `${row.account_code} — ${row.account_name}`
                                : "Select account"
                            }
                          />
                        </SelectTrigger>
                        <SelectContent>
                          {accounts.map((account) => (
                            <SelectItem key={account.id} value={String(account.id)}>
                              {account.code} — {account.name}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                    </TableCell>
                    <TableCell>{row.is_required ? "Yes" : "No"}</TableCell>
                    <TableCell className="text-right">
                      <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={!selected || saveMapping.isPending}
                        onClick={() =>
                          saveMapping.mutate({
                            mappingKey: row.mapping_key,
                            accountId: Number(selected),
                          })
                        }
                      >
                        Save
                      </Button>
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
        </div>
      </section>

      <section className="space-y-3">
        <h2 className="text-sm font-semibold">Tax codes</h2>
        <div className="grid gap-3 sm:grid-cols-4">
          <div className="space-y-1">
            <Label>Code</Label>
            <Input
              value={taxForm.code}
              onChange={(e) => setTaxForm((s) => ({ ...s, code: e.target.value }))}
            />
          </div>
          <div className="space-y-1">
            <Label>Name</Label>
            <Input
              value={taxForm.name}
              onChange={(e) => setTaxForm((s) => ({ ...s, name: e.target.value }))}
            />
          </div>
          <div className="space-y-1">
            <Label>Treatment</Label>
            <Select
              value={taxForm.treatment}
              onValueChange={(v) => setTaxForm((s) => ({ ...s, treatment: v }))}
            >
              <SelectTrigger>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="standard">Standard</SelectItem>
                <SelectItem value="reduced">Reduced</SelectItem>
                <SelectItem value="zero_rated">Zero-rated</SelectItem>
                <SelectItem value="exempt">Exempt</SelectItem>
                <SelectItem value="out_of_scope">Out of scope</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div className="space-y-1">
            <Label>Rate %</Label>
            <Input
              value={taxForm.rate}
              onChange={(e) => setTaxForm((s) => ({ ...s, rate: e.target.value }))}
            />
          </div>
        </div>
        <Button type="button" onClick={() => saveTax.mutate()} disabled={saveTax.isPending}>
          Save tax code
        </Button>

        <div className="overflow-x-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Code</TableHead>
                <TableHead>Name</TableHead>
                <TableHead>Treatment</TableHead>
                <TableHead className="text-right">Rate</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {taxCodes.map((row) => (
                <TableRow key={row.id}>
                  <TableCell>{row.code}</TableCell>
                  <TableCell>{row.name}</TableCell>
                  <TableCell>{row.treatment}</TableCell>
                  <TableCell className="text-right tabular-nums">{row.rate}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      </section>
    </div>
  );
}
