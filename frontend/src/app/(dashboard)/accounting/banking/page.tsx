"use client";

import Link from "next/link";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useMemo, useState } from "react";
import { toast } from "sonner";
import { BdtCurrencyField } from "@/components/accounting/bdt-currency-field";
import { PageHeader } from "@/components/shared/page-header";
import { Badge } from "@/components/ui/badge";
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
import { Textarea } from "@/components/ui/textarea";
import api from "@/lib/api";
import {
  calculateReconciliationDifference,
  isReconciliationBalanced,
  validateBankTransfer,
} from "@/lib/accounting-banking";
import { formatBdtLabel } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";

interface BankAccountRow {
  id: number;
  name: string;
  bank_name?: string | null;
  account_number?: string | null;
  account_type?: string | null;
  currency?: string | null;
  opening_balance?: number;
  current_balance: number;
  is_active: boolean;
  is_default: boolean;
  ledger_account?: { code: string; name: string } | null;
}

interface BankTransactionRow {
  id: number;
  transaction_date: string;
  type: string;
  reference_no?: string | null;
  description?: string | null;
  amount: number;
  balance_after: number;
  status: string;
}

export default function AccountingBankingPage() {
  const queryClient = useQueryClient();
  const [selectedAccountId, setSelectedAccountId] = useState<string>("");
  const [createForm, setCreateForm] = useState({
    name: "",
    bank_name: "",
    account_number: "",
    account_type: "current",
  });
  const [transferForm, setTransferForm] = useState({
    from_bank_account_id: "",
    to_bank_account_id: "",
    transfer_date: new Date().toISOString().slice(0, 10),
    amount: "",
    reference_no: "",
    description: "",
  });
  const [reconcileForm, setReconcileForm] = useState({
    statement_date: new Date().toISOString().slice(0, 10),
    opening_balance: "",
    statement_balance: "",
    notes: "",
  });

  const { data: accounts = [], isLoading } = useQuery({
    queryKey: ["accounting-bank-accounts"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<BankAccountRow[]>>("/accounting/bank-accounts");
      return data.data;
    },
  });

  const selectedAccount = useMemo(
    () => accounts.find((row) => String(row.id) === selectedAccountId) ?? null,
    [accounts, selectedAccountId]
  );

  const { data: transactions = [], isLoading: transactionsLoading } = useQuery({
    queryKey: ["accounting-bank-transactions", selectedAccountId],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<BankTransactionRow[]>>(
        `/accounting/bank-accounts/${selectedAccountId}/transactions`
      );
      return data.data;
    },
    enabled: Boolean(selectedAccountId),
  });

  const bookBalance = Number(selectedAccount?.current_balance ?? 0);
  const statementClosing = Number(reconcileForm.statement_balance || 0);
  const reconciliationDifference = calculateReconciliationDifference({
    statementClosingBalance: statementClosing,
    bookBalance,
  });
  const canCompleteReconciliation = isReconciliationBalanced(reconciliationDifference);

  const create = useMutation({
    mutationFn: async () => {
      const { data } = await api.post("/accounting/bank-accounts", {
        ...createForm,
        currency: "BDT",
      });
      return data;
    },
    onSuccess: () => {
      toast.success("Bank account created");
      setCreateForm({ name: "", bank_name: "", account_number: "", account_type: "current" });
      queryClient.invalidateQueries({ queryKey: ["accounting-bank-accounts"] });
    },
    onError: () => toast.error("Failed to create bank account"),
  });

  const transfer = useMutation({
    mutationFn: async () => {
      const { data } = await api.post("/accounting/bank-accounts/transfer", {
        from_bank_account_id: Number(transferForm.from_bank_account_id),
        to_bank_account_id: Number(transferForm.to_bank_account_id),
        transfer_date: transferForm.transfer_date,
        amount: Number(transferForm.amount),
        reference_no: transferForm.reference_no || undefined,
        description: transferForm.description || undefined,
      });
      return data;
    },
    onSuccess: () => {
      toast.success("Transfer posted");
      setTransferForm((current) => ({
        ...current,
        amount: "",
        reference_no: "",
        description: "",
      }));
      queryClient.invalidateQueries({ queryKey: ["accounting-bank-accounts"] });
      queryClient.invalidateQueries({ queryKey: ["accounting-bank-transactions"] });
    },
    onError: () => toast.error("Failed to post transfer"),
  });

  const reconcile = useMutation({
    mutationFn: async () => {
      const { data } = await api.post(
        `/accounting/bank-accounts/${selectedAccountId}/reconcile`,
        {
          statement_date: reconcileForm.statement_date,
          statement_balance: Number(reconcileForm.statement_balance),
          notes: reconcileForm.notes || undefined,
        }
      );
      return data;
    },
    onSuccess: () => {
      toast.success("Reconciliation completed");
      queryClient.invalidateQueries({ queryKey: ["accounting-bank-transactions"] });
    },
    onError: () => toast.error("Reconciliation failed — difference must be zero"),
  });

  const transferError = validateBankTransfer({
    fromBankAccountId: transferForm.from_bank_account_id,
    toBankAccountId: transferForm.to_bank_account_id,
    amount: transferForm.amount,
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-4 sm:p-6">
      <PageHeader title="Banking" description="Bank accounts, transfers, and reconciliation">
        <Button variant="outline" asChild>
          <Link href="/accounting">Back</Link>
        </Button>
      </PageHeader>

      <section className="space-y-3 rounded-lg border p-4">
        <h2 className="text-sm font-semibold">Add bank account</h2>
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
          <div className="space-y-1">
            <Label>Name</Label>
            <Input
              value={createForm.name}
              onChange={(e) => setCreateForm((s) => ({ ...s, name: e.target.value }))}
            />
          </div>
          <div className="space-y-1">
            <Label>Bank</Label>
            <Input
              value={createForm.bank_name}
              onChange={(e) => setCreateForm((s) => ({ ...s, bank_name: e.target.value }))}
            />
          </div>
          <div className="space-y-1">
            <Label>Account number</Label>
            <Input
              value={createForm.account_number}
              onChange={(e) => setCreateForm((s) => ({ ...s, account_number: e.target.value }))}
            />
          </div>
          <BdtCurrencyField />
          <div className="flex items-end">
            <Button
              type="button"
              onClick={() => create.mutate()}
              disabled={!createForm.name || create.isPending}
            >
              Create
            </Button>
          </div>
        </div>
      </section>

      <section className="space-y-3">
        <h2 className="text-sm font-semibold">Bank accounts</h2>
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
                  <TableHead />
                </TableRow>
              </TableHeader>
              <TableBody>
                {accounts.map((row) => (
                  <TableRow key={row.id}>
                    <TableCell>
                      <button
                        type="button"
                        className="text-left text-primary underline-offset-2 hover:underline"
                        onClick={() => setSelectedAccountId(String(row.id))}
                      >
                        {row.name}
                      </button>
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
                    <TableCell className="text-right">
                      <Button
                        variant={selectedAccountId === String(row.id) ? "default" : "outline"}
                        size="sm"
                        type="button"
                        onClick={() => setSelectedAccountId(String(row.id))}
                      >
                        Detail
                      </Button>
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        )}
      </section>

      <section className="space-y-3 rounded-lg border p-4">
        <h2 className="text-sm font-semibold">Transfer between accounts</h2>
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          <div className="space-y-1">
            <Label>Source account</Label>
            <Select
              value={transferForm.from_bank_account_id}
              onValueChange={(value) =>
                setTransferForm((current) => ({ ...current, from_bank_account_id: value }))
              }
            >
              <SelectTrigger>
                <SelectValue placeholder="Select source" />
              </SelectTrigger>
              <SelectContent>
                {accounts.map((account) => (
                  <SelectItem key={account.id} value={String(account.id)}>
                    {account.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className="space-y-1">
            <Label>Destination account</Label>
            <Select
              value={transferForm.to_bank_account_id}
              onValueChange={(value) =>
                setTransferForm((current) => ({ ...current, to_bank_account_id: value }))
              }
            >
              <SelectTrigger>
                <SelectValue placeholder="Select destination" />
              </SelectTrigger>
              <SelectContent>
                {accounts.map((account) => (
                  <SelectItem key={account.id} value={String(account.id)}>
                    {account.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className="space-y-1">
            <Label>Transfer date</Label>
            <Input
              type="date"
              value={transferForm.transfer_date}
              onChange={(e) =>
                setTransferForm((current) => ({ ...current, transfer_date: e.target.value }))
              }
            />
          </div>
          <div className="space-y-1">
            <Label>Amount (BDT)</Label>
            <Input
              type="number"
              min="0"
              step="0.01"
              value={transferForm.amount}
              onChange={(e) => setTransferForm((current) => ({ ...current, amount: e.target.value }))}
            />
          </div>
          <div className="space-y-1">
            <Label>Reference</Label>
            <Input
              value={transferForm.reference_no}
              onChange={(e) =>
                setTransferForm((current) => ({ ...current, reference_no: e.target.value }))
              }
            />
          </div>
          <div className="space-y-1">
            <Label>Description</Label>
            <Input
              value={transferForm.description}
              onChange={(e) =>
                setTransferForm((current) => ({ ...current, description: e.target.value }))
              }
            />
          </div>
        </div>
        {transferError ? <p className="text-sm text-destructive">{transferError}</p> : null}
        <Button
          type="button"
          onClick={() => transfer.mutate()}
          disabled={Boolean(transferError) || transfer.isPending}
        >
          Post transfer
        </Button>
      </section>

      {selectedAccount ? (
        <section className="space-y-4 rounded-lg border p-4">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h2 className="text-sm font-semibold">Reconciliation — {selectedAccount.name}</h2>
              <p className="text-xs text-muted-foreground">
                Book balance {formatBdtLabel(bookBalance)} · complete when difference is zero
              </p>
            </div>
            <Badge variant="outline">BDT only</Badge>
          </div>

          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div className="space-y-1">
              <Label>Statement date</Label>
              <Input
                type="date"
                value={reconcileForm.statement_date}
                onChange={(e) =>
                  setReconcileForm((current) => ({ ...current, statement_date: e.target.value }))
                }
              />
            </div>
            <div className="space-y-1">
              <Label>Opening balance (statement)</Label>
              <Input
                type="number"
                step="0.01"
                value={reconcileForm.opening_balance}
                onChange={(e) =>
                  setReconcileForm((current) => ({ ...current, opening_balance: e.target.value }))
                }
              />
            </div>
            <div className="space-y-1">
              <Label>Closing balance (statement)</Label>
              <Input
                type="number"
                step="0.01"
                value={reconcileForm.statement_balance}
                onChange={(e) =>
                  setReconcileForm((current) => ({ ...current, statement_balance: e.target.value }))
                }
              />
            </div>
            <div className="space-y-1">
              <Label>Book balance</Label>
              <Input value={formatBdtLabel(bookBalance)} disabled className="bg-muted" />
            </div>
          </div>

          <div className="flex flex-wrap gap-4 text-sm">
            <span>
              Difference:{" "}
              <strong className={canCompleteReconciliation ? "text-green-600" : "text-destructive"}>
                {formatBdtLabel(reconciliationDifference)}
              </strong>
            </span>
          </div>

          <div className="space-y-1">
            <Label>Notes</Label>
            <Textarea
              value={reconcileForm.notes}
              onChange={(e) => setReconcileForm((current) => ({ ...current, notes: e.target.value }))}
              rows={2}
            />
          </div>

          <Button
            type="button"
            onClick={() => reconcile.mutate()}
            disabled={!canCompleteReconciliation || reconcile.isPending}
          >
            Complete reconciliation
          </Button>

          <div className="space-y-2">
            <h3 className="text-sm font-medium">Recent transactions</h3>
            {transactionsLoading ? (
              <p className="text-sm text-muted-foreground">Loading transactions…</p>
            ) : (
              <div className="overflow-x-auto rounded-lg border">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>Date</TableHead>
                      <TableHead>Type</TableHead>
                      <TableHead>Reference</TableHead>
                      <TableHead>Description</TableHead>
                      <TableHead className="text-right">Amount</TableHead>
                      <TableHead>Status</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {transactions.length === 0 ? (
                      <TableRow>
                        <TableCell colSpan={6} className="text-muted-foreground">
                          No transactions for this account.
                        </TableCell>
                      </TableRow>
                    ) : (
                      transactions.map((txn) => (
                        <TableRow key={txn.id}>
                          <TableCell>{txn.transaction_date}</TableCell>
                          <TableCell>{txn.type}</TableCell>
                          <TableCell>{txn.reference_no || "—"}</TableCell>
                          <TableCell>{txn.description || "—"}</TableCell>
                          <TableCell className="text-right tabular-nums">
                            {formatBdtLabel(txn.amount)}
                          </TableCell>
                          <TableCell>{txn.status}</TableCell>
                        </TableRow>
                      ))
                    )}
                  </TableBody>
                </Table>
              </div>
            )}
          </div>
        </section>
      ) : (
        <p className="text-sm text-muted-foreground">
          Select a bank account to review transactions and reconcile.
        </p>
      )}
    </div>
  );
}
