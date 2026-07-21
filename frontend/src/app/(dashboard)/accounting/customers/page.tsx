"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { useEffect, useState } from "react";
import { PageHeader } from "@/components/shared/page-header";
import { SearchInput } from "@/components/shared/search-input";
import { Button } from "@/components/ui/button";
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

interface AccountingCustomerRow {
  id: number;
  code?: string | null;
  name: string;
  phone?: string | null;
  balance: number;
  balance_nature: string;
  balance_label: string;
  overdue: number;
}

export default function AccountingCustomersPage() {
  const [search, setSearch] = useState("");
  const [debounced, setDebounced] = useState("");

  useEffect(() => {
    const t = window.setTimeout(() => setDebounced(search), 300);
    return () => window.clearTimeout(t);
  }, [search]);

  const { data = [], isLoading } = useQuery({
    queryKey: ["accounting-customers", debounced],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<AccountingCustomerRow[]>>(
        "/accounting/customers",
        { params: { search: debounced || undefined } }
      );
      return data.data;
    },
  });

  return (
    <div className="flex flex-1 flex-col gap-4 p-4 sm:p-6">
      <PageHeader
        title="Customers & Receivables"
        description="Shared Sales customer master with accounting balances"
      >
        <Button variant="outline" asChild>
          <Link href="/accounting">Back</Link>
        </Button>
      </PageHeader>

      <div className="max-w-md">
        <SearchInput value={search} onChange={setSearch} placeholder="Search name, code, phone, TIN, BIN…" />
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
                <TableHead>Phone</TableHead>
                <TableHead className="text-right">Balance</TableHead>
                <TableHead>Nature</TableHead>
                <TableHead className="text-right">Overdue</TableHead>
                <TableHead />
              </TableRow>
            </TableHeader>
            <TableBody>
              {data.map((row) => (
                <TableRow key={row.id}>
                  <TableCell className="tabular-nums">{row.code || "—"}</TableCell>
                  <TableCell>{row.name}</TableCell>
                  <TableCell>{row.phone || "—"}</TableCell>
                  <TableCell className="text-right tabular-nums">{formatBdtLabel(row.balance)}</TableCell>
                  <TableCell className="text-muted-foreground">{row.balance_label}</TableCell>
                  <TableCell className="text-right tabular-nums">{formatBdtLabel(row.overdue)}</TableCell>
                  <TableCell className="text-right">
                    <Button variant="outline" size="sm" asChild>
                      <Link href={`/accounting/customers/${row.id}`}>Open</Link>
                    </Button>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}
    </div>
  );
}
