"use client";

import { useQuery } from "@tanstack/react-query";
import { ArrowLeft } from "lucide-react";
import Link from "next/link";
import { useParams } from "next/navigation";
import { PageHeader } from "@/components/shared/page-header";
import { StatusBadge } from "@/components/shared/status-badge";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import api from "@/lib/api";
import { formatBdt, formatDate } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";
import type {
  AgingReport,
  Customer,
  CustomerTransaction,
  LedgerReport,
} from "@/types/crm";

export default function CustomerDetailPage() {
  const params = useParams();
  const id = params.id as string;

  const { data: customer, isLoading } = useQuery({
    queryKey: ["customer", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<Customer>>(
        `/sales/customers/${id}`
      );
      return res.data;
    },
  });

  const { data: ledger } = useQuery({
    queryKey: ["customer-ledger", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<LedgerReport>>(
        `/sales/customers/${id}/ledger`
      );
      return res.data;
    },
    enabled: !!id,
  });

  const { data: aging } = useQuery({
    queryKey: ["customer-aging", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<AgingReport>>(
        `/sales/customers/${id}/aging`
      );
      return res.data;
    },
    enabled: !!id,
  });

  const { data: transactions } = useQuery({
    queryKey: ["customer-transactions", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<CustomerTransaction[]>>(
        `/sales/customers/${id}/transactions`
      );
      return res.data;
    },
    enabled: !!id,
  });

  if (isLoading) {
    return (
      <div className="flex flex-1 flex-col gap-6 p-6">
        <Skeleton className="h-10 w-64" />
        <Skeleton className="h-48 w-full" />
      </div>
    );
  }

  if (!customer) {
    return (
      <div className="p-6 text-muted-foreground">
        Customer not found.{" "}
        <Link href="/sales/customers" className="text-emerald-600 hover:underline">
          Back to list
        </Link>
      </div>
    );
  }

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <div className="flex items-center gap-3">
        <Button variant="ghost" size="icon" asChild>
          <Link href="/sales/customers">
            <ArrowLeft className="h-4 w-4" />
          </Link>
        </Button>
        <PageHeader
          title={customer.name}
          description={`${customer.code} · ${customer.customer_type ?? "Customer"}`}
          className="flex-1 border-0 pb-0"
        >
          <StatusBadge status={customer.status} />
        </PageHeader>
      </div>

      <Tabs defaultValue="overview">
        <TabsList>
          <TabsTrigger value="overview">Overview</TabsTrigger>
          <TabsTrigger value="ledger">Ledger</TabsTrigger>
          <TabsTrigger value="aging">Aging</TabsTrigger>
          <TabsTrigger value="transactions">Transactions</TabsTrigger>
          <TabsTrigger value="projects">Projects</TabsTrigger>
        </TabsList>

        <TabsContent value="overview" className="mt-6">
          <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            <Card>
              <CardHeader className="pb-2">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                  Contact
                </CardTitle>
              </CardHeader>
              <CardContent className="space-y-1 text-sm">
                <p>{customer.contact_person ?? "—"}</p>
                <p>{customer.phone ?? "—"}</p>
                <p className="text-muted-foreground">{customer.email ?? "—"}</p>
              </CardContent>
            </Card>
            <Card>
              <CardHeader className="pb-2">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                  Financial
                </CardTitle>
              </CardHeader>
              <CardContent className="space-y-1 text-sm">
                <p>Credit limit: {formatBdt(customer.credit_limit)}</p>
                <p>Opening balance: {formatBdt(customer.opening_balance)}</p>
                <p>Payment terms: {customer.payment_terms_days ?? 0} days</p>
              </CardContent>
            </Card>
            <Card>
              <CardHeader className="pb-2">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                  Tax & compliance
                </CardTitle>
              </CardHeader>
              <CardContent className="space-y-1 text-sm">
                <p>TIN: {customer.tin_number ?? "—"}</p>
                <p>BIN: {customer.bin_number ?? "—"}</p>
                <p>
                  VAT registered:{" "}
                  {customer.is_vat_registered ? (
                    <Badge variant="outline" className="ml-1">Yes</Badge>
                  ) : (
                    "No"
                  )}
                </p>
              </CardContent>
            </Card>
            <Card className="md:col-span-2">
              <CardHeader className="pb-2">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                  Addresses
                </CardTitle>
              </CardHeader>
              <CardContent className="grid gap-4 text-sm md:grid-cols-2">
                <div>
                  <p className="font-medium">Billing</p>
                  <p className="text-muted-foreground">{customer.billing_address ?? "—"}</p>
                </div>
                <div>
                  <p className="font-medium">Site</p>
                  <p className="text-muted-foreground">{customer.site_address ?? "—"}</p>
                </div>
              </CardContent>
            </Card>
            {customer.notes && (
              <Card>
                <CardHeader className="pb-2">
                  <CardTitle className="text-sm font-medium text-muted-foreground">
                    Notes
                  </CardTitle>
                </CardHeader>
                <CardContent className="text-sm text-muted-foreground">
                  {customer.notes}
                </CardContent>
              </Card>
            )}
          </div>
        </TabsContent>

        <TabsContent value="ledger" className="mt-6">
          <Card>
            <CardHeader>
              <CardTitle className="text-base">Accounts receivable ledger</CardTitle>
              {ledger && (
                <p className="text-sm text-muted-foreground">
                  Opening {formatBdt(ledger.opening_balance)} → Closing{" "}
                  {formatBdt(ledger.closing_balance)}
                </p>
              )}
            </CardHeader>
            <CardContent className="p-0">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Date</TableHead>
                    <TableHead>Type</TableHead>
                    <TableHead>Reference</TableHead>
                    <TableHead className="text-right">Debit</TableHead>
                    <TableHead className="text-right">Credit</TableHead>
                    <TableHead className="text-right">Balance</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {!ledger?.movements?.length && (
                    <TableRow>
                      <TableCell colSpan={6} className="text-center text-muted-foreground">
                        No ledger entries
                      </TableCell>
                    </TableRow>
                  )}
                  {ledger?.movements?.map((entry, i) => (
                    <TableRow key={`${entry.reference}-${i}`}>
                      <TableCell>{formatDate(entry.date)}</TableCell>
                      <TableCell className="capitalize">{entry.type}</TableCell>
                      <TableCell className="font-mono text-sm">{entry.reference}</TableCell>
                      <TableCell className="text-right tabular-nums">
                        {entry.debit ? formatBdt(entry.debit) : "—"}
                      </TableCell>
                      <TableCell className="text-right tabular-nums">
                        {entry.credit ? formatBdt(entry.credit) : "—"}
                      </TableCell>
                      <TableCell className="text-right tabular-nums font-medium">
                        {entry.balance != null ? formatBdt(entry.balance) : "—"}
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value="aging" className="mt-6">
          <div className="grid gap-4 md:grid-cols-3 lg:grid-cols-6">
            {aging &&
              Object.entries(aging.buckets).map(([bucket, amount]) => (
                <Card key={bucket}>
                  <CardHeader className="pb-2">
                    <CardTitle className="text-xs font-medium uppercase text-muted-foreground">
                      {bucket.replace(/_/g, " ")}
                    </CardTitle>
                  </CardHeader>
                  <CardContent className="text-lg font-semibold tabular-nums">
                    {formatBdt(amount)}
                  </CardContent>
                </Card>
              ))}
          </div>
          {aging && (
            <p className="mt-4 text-sm text-muted-foreground">
              Total outstanding: {formatBdt(aging.total_outstanding)}
            </p>
          )}
          <Card className="mt-4">
            <CardContent className="p-0 pt-4">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Invoice</TableHead>
                    <TableHead>Due date</TableHead>
                    <TableHead className="text-right">Balance</TableHead>
                    <TableHead className="text-right">Days overdue</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {!aging?.invoices?.length && (
                    <TableRow>
                      <TableCell colSpan={4} className="text-center text-muted-foreground">
                        No outstanding invoices
                      </TableCell>
                    </TableRow>
                  )}
                  {aging?.invoices?.map((inv) => (
                    <TableRow key={inv.invoice_id}>
                      <TableCell className="font-mono text-sm">{inv.invoice_number}</TableCell>
                      <TableCell>{inv.due_date ? formatDate(inv.due_date) : "—"}</TableCell>
                      <TableCell className="text-right tabular-nums">
                        {formatBdt(inv.balance_amount)}
                      </TableCell>
                      <TableCell className="text-right">{inv.days_overdue}</TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value="transactions" className="mt-6">
          <Card>
            <CardContent className="p-0 pt-4">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Invoice</TableHead>
                    <TableHead>Date</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead className="text-right">Total</TableHead>
                    <TableHead className="text-right">Paid</TableHead>
                    <TableHead className="text-right">Balance</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {!transactions?.length && (
                    <TableRow>
                      <TableCell colSpan={6} className="text-center text-muted-foreground">
                        No transactions
                      </TableCell>
                    </TableRow>
                  )}
                  {transactions?.map((tx) => (
                    <TableRow key={tx.id}>
                      <TableCell className="font-mono text-sm">{tx.invoice_number}</TableCell>
                      <TableCell>{formatDate(tx.invoice_date)}</TableCell>
                      <TableCell>
                        <StatusBadge status={tx.status} />
                      </TableCell>
                      <TableCell className="text-right tabular-nums">
                        {formatBdt(tx.total_amount)}
                      </TableCell>
                      <TableCell className="text-right tabular-nums">
                        {formatBdt(tx.paid_amount)}
                      </TableCell>
                      <TableCell className="text-right tabular-nums">
                        {formatBdt(tx.balance_amount)}
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value="projects" className="mt-6">
          <Card>
            <CardContent className="p-0 pt-4">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Code</TableHead>
                    <TableHead>Name</TableHead>
                    <TableHead>Stage</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead className="text-right">Capacity (kW)</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {!customer.projects?.length && (
                    <TableRow>
                      <TableCell colSpan={5} className="text-center text-muted-foreground">
                        No linked projects
                      </TableCell>
                    </TableRow>
                  )}
                  {customer.projects?.map((project) => (
                    <TableRow key={project.id}>
                      <TableCell className="font-mono text-sm">{project.code ?? "—"}</TableCell>
                      <TableCell className="font-medium">{project.name}</TableCell>
                      <TableCell className="capitalize">{project.stage ?? "—"}</TableCell>
                      <TableCell>
                        {project.status ? <StatusBadge status={project.status} /> : "—"}
                      </TableCell>
                      <TableCell className="text-right tabular-nums">
                        {project.capacity_kw ?? "—"}
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </CardContent>
          </Card>
        </TabsContent>
      </Tabs>
    </div>
  );
}
