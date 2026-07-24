"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { useEffect, useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
import { SearchInput } from "@/components/shared/search-input";
import { Button } from "@/components/ui/button";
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
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import api from "@/lib/api";
import { formatBdtLabel, formatDate } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";

const FILTERS = [
  { value: "open_active", label: "Open & accounting-active" },
  { value: "overdue", label: "Overdue balances" },
  { value: "credit", label: "Credit / advances" },
  { value: "unapplied", label: "Unapplied receipts" },
  { value: "zero_history", label: "Zero balance with history" },
  { value: "all_active", label: "All accounting-active" },
  { value: "all_customers", label: "All customers" },
  { value: "pending_billing", label: "Pending Billing (not AR)" },
] as const;

type CustomerFilter = (typeof FILTERS)[number]["value"];

interface AccountingCustomerRow {
  id: number;
  code?: string | null;
  name?: string | null;
  posted_invoiced?: number;
  payments_received?: number;
  advances?: number;
  unapplied?: number;
  credit_notes?: number;
  debit_balance?: number;
  credit_balance?: number;
  net_balance?: number;
  oldest_due_date?: string | null;
  ageing_status?: string | null;
  last_activity_at?: string | null;
  quotation_id?: number;
  quotation_number?: string;
  project_name?: string | null;
  contract_value?: number;
  note?: string;
  status?: string;
  outcome_status?: string | null;
}

function isFilter(value: string | null): value is CustomerFilter {
  return FILTERS.some((f) => f.value === value);
}

export default function AccountingCustomersPage() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const initialFilter = searchParams.get("filter");
  const [filter, setFilter] = useState<CustomerFilter>(
    isFilter(initialFilter) ? initialFilter : "open_active"
  );
  const [search, setSearch] = useState("");
  const [debounced, setDebounced] = useState("");

  useEffect(() => {
    const next = searchParams.get("filter");
    if (isFilter(next) && next !== filter) setFilter(next);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- sync URL → state only
  }, [searchParams]);

  useEffect(() => {
    const t = window.setTimeout(() => setDebounced(search), 300);
    return () => window.clearTimeout(t);
  }, [search]);

  const onFilterChange = (value: CustomerFilter) => {
    setFilter(value);
    const params = new URLSearchParams(searchParams.toString());
    params.set("filter", value);
    router.replace(`/accounting/customers?${params.toString()}`);
  };

  const { data = [], isLoading } = useQuery({
    queryKey: ["accounting-customers", filter, debounced],
    queryFn: async () => {
      const { data } = await api.get<
        ApiSuccessResponse<{ filter: string; rows: AccountingCustomerRow[] }>
      >("/accounting/customers", {
        params: { filter, search: debounced || undefined },
      });
      return data.data.rows ?? [];
    },
  });

  const pendingBilling = filter === "pending_billing";

  return (
    <div className="flex flex-1 flex-col gap-4 p-4 sm:p-6">
      <PageHeader
        title="Customers & Receivables"
        description="Accounting-active customers, balances, advances, and pending billing"
      >
        <div className="flex flex-wrap gap-2">
          <PermissionGate action={ACTION_PERMISSIONS.accounting.receiptCreate}>
            <Button asChild className="bg-emerald-600 hover:bg-emerald-500">
              <Link href="/accounting/receipts/new">Record Receipt</Link>
            </Button>
          </PermissionGate>
          <PermissionGate action={ACTION_PERMISSIONS.accounting.receiptView}>
            <Button variant="outline" asChild>
              <Link href="/accounting/advances">Customer Advances</Link>
            </Button>
          </PermissionGate>
          <Button variant="outline" asChild>
            <Link href="/accounting">Back</Link>
          </Button>
        </div>
      </PageHeader>

      <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div className="w-full max-w-xs">
          <Select value={filter} onValueChange={(v) => onFilterChange(v as CustomerFilter)}>
            <SelectTrigger>
              <SelectValue placeholder="Filter" />
            </SelectTrigger>
            <SelectContent>
              {FILTERS.map((f) => (
                <SelectItem key={f.value} value={f.value}>
                  {f.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className="max-w-md flex-1">
          <SearchInput
            value={search}
            onChange={setSearch}
            placeholder="Search name, code, phone…"
          />
        </div>
      </div>

      {isLoading ? (
        <p className="text-sm text-muted-foreground">Loading customers…</p>
      ) : (
        <div className="overflow-x-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Code</TableHead>
                <TableHead>Customer</TableHead>
                {pendingBilling ? (
                  <>
                    <TableHead>Quotation</TableHead>
                    <TableHead>Project</TableHead>
                    <TableHead className="text-right">Contract</TableHead>
                    <TableHead>Note</TableHead>
                  </>
                ) : (
                  <>
                    <TableHead className="text-right">Posted invoiced</TableHead>
                    <TableHead className="text-right">Payments</TableHead>
                    <TableHead className="text-right">Advances</TableHead>
                    <TableHead className="text-right">Unapplied</TableHead>
                    <TableHead className="text-right">Credit notes</TableHead>
                    <TableHead className="text-right">Debit bal.</TableHead>
                    <TableHead className="text-right">Credit bal.</TableHead>
                    <TableHead className="text-right">Net</TableHead>
                    <TableHead>Oldest due</TableHead>
                    <TableHead>Ageing</TableHead>
                    <TableHead>Last activity</TableHead>
                  </>
                )}
                <TableHead />
              </TableRow>
            </TableHeader>
            <TableBody>
              {data.length === 0 ? (
                <TableRow>
                  <TableCell
                    colSpan={pendingBilling ? 7 : 14}
                    className="text-center text-muted-foreground"
                  >
                    No customers match this filter
                  </TableCell>
                </TableRow>
              ) : (
                data.map((row) => (
                  <TableRow key={pendingBilling ? `${row.id}-${row.quotation_id}` : row.id}>
                    <TableCell className="tabular-nums">{row.code || "—"}</TableCell>
                    <TableCell>{row.name || "—"}</TableCell>
                    {pendingBilling ? (
                      <>
                        <TableCell className="font-mono text-sm">
                          {row.quotation_number || "—"}
                        </TableCell>
                        <TableCell>{row.project_name || "—"}</TableCell>
                        <TableCell className="text-right tabular-nums">
                          {formatBdtLabel(row.contract_value ?? 0)}
                        </TableCell>
                        <TableCell className="max-w-xs text-muted-foreground">
                          {row.note || "—"}
                        </TableCell>
                      </>
                    ) : (
                      <>
                        <TableCell className="text-right tabular-nums">
                          {formatBdtLabel(row.posted_invoiced ?? 0)}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                          {formatBdtLabel(row.payments_received ?? 0)}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                          {formatBdtLabel(row.advances ?? 0)}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                          {formatBdtLabel(row.unapplied ?? 0)}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                          {formatBdtLabel(row.credit_notes ?? 0)}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                          {formatBdtLabel(row.debit_balance ?? 0)}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                          {formatBdtLabel(row.credit_balance ?? 0)}
                        </TableCell>
                        <TableCell className="text-right tabular-nums font-medium">
                          {formatBdtLabel(row.net_balance ?? 0)}
                        </TableCell>
                        <TableCell>
                          {row.oldest_due_date ? formatDate(String(row.oldest_due_date)) : "—"}
                        </TableCell>
                        <TableCell className="capitalize">{row.ageing_status || "—"}</TableCell>
                        <TableCell>
                          {row.last_activity_at
                            ? formatDate(String(row.last_activity_at))
                            : "—"}
                        </TableCell>
                      </>
                    )}
                    <TableCell className="text-right">
                      {row.id ? (
                        <Button variant="outline" size="sm" asChild>
                          <Link href={`/accounting/customers/${row.id}`}>Open</Link>
                        </Button>
                      ) : null}
                    </TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        </div>
      )}
    </div>
  );
}
