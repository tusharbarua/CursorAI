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
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import api from "@/lib/api";
import { formatBdtLabel } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";

interface BankAccountRow {
  id: number;
  name: string;
  bank_name?: string | null;
  account_number?: string | null;
  account_type?: string | null;
  currency?: string | null;
  current_balance: number;
  is_active: boolean;
  is_default: boolean;
  ledger_account?: { code: string; name: string } | null;
}

export default function AccountingBankingPage() {
  const queryClient = useQueryClient();
  const [form, setForm] = useState({
    name: "",
    bank_name: "",
    account_number: "",
    account_type: "current",
  });

  const { data = [], isLoading } = useQuery({
    queryKey: ["accounting-bank-accounts"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<BankAccountRow[]>>("/accounting/bank-accounts");
      return data.data;
    },
  });

  const create = useMutation({
    mutationFn: async () => {
      const { data } = await api.post("/accounting/bank-accounts", form);
      return data;
    },
    onSuccess: () => {
      toast.success("Bank account created");
      setForm({ name: "", bank_name: "", account_number: "", account_type: "current" });
      queryClient.invalidateQueries({ queryKey: ["accounting-bank-accounts"] });
    },
    onError: () => toast.error("Failed to create bank account"),
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-4 sm:p-6">
      <PageHeader title="Banking" description="Bank accounts linked to the chart of accounts">
        <Button variant="outline" asChild>
          <Link href="/accounting">Back</Link>
        </Button>
      </PageHeader>

      <section className="space-y-3">
        <h2 className="text-sm font-semibold">Add bank account</h2>
        <div className="grid gap-3 sm:grid-cols-4">
          <div className="space-y-1">
            <Label>Name</Label>
            <Input
              value={form.name}
              onChange={(e) => setForm((s) => ({ ...s, name: e.target.value }))}
            />
          </div>
          <div className="space-y-1">
            <Label>Bank</Label>
            <Input
              value={form.bank_name}
              onChange={(e) => setForm((s) => ({ ...s, bank_name: e.target.value }))}
            />
          </div>
          <div className="space-y-1">
            <Label>Account number</Label>
            <Input
              value={form.account_number}
              onChange={(e) => setForm((s) => ({ ...s, account_number: e.target.value }))}
            />
          </div>
          <div className="flex items-end">
            <Button
              type="button"
              onClick={() => create.mutate()}
              disabled={!form.name || create.isPending}
            >
              Create
            </Button>
          </div>
        </div>
      </section>

      {isLoading ? (
        <p className="text-sm text-muted-foreground">Loading bank accounts…</p>
      ) : (
        <div className="overflow-x-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Name</TableHead>
                <TableHead>Bank</TableHead>
                <TableHead>Account No.</TableHead>
                <TableHead>GL Account</TableHead>
                <TableHead className="text-right">Balance</TableHead>
                <TableHead>Status</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {data.map((row) => (
                <TableRow key={row.id}>
                  <TableCell>
                    {row.name}
                    {row.is_default ? (
                      <span className="ml-2 text-xs text-muted-foreground">default</span>
                    ) : null}
                  </TableCell>
                  <TableCell>{row.bank_name || "—"}</TableCell>
                  <TableCell className="tabular-nums">{row.account_number || "—"}</TableCell>
                  <TableCell>
                    {row.ledger_account
                      ? `${row.ledger_account.code} — ${row.ledger_account.name}`
                      : "Not linked"}
                  </TableCell>
                  <TableCell className="text-right tabular-nums">
                    {formatBdtLabel(Number(row.current_balance || 0))}
                  </TableCell>
                  <TableCell>{row.is_active ? "Active" : "Inactive"}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}
    </div>
  );
}
