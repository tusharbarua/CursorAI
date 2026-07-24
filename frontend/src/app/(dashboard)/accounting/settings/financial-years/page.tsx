"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useState } from "react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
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
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { Textarea } from "@/components/ui/textarea";
import { getApiErrorMessage } from "@/lib/api-error";
import api from "@/lib/api";
import { formatDate } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";

interface FiscalPeriodRow {
  id: number;
  name: string;
  period_number: number;
  start_date: string;
  end_date: string;
  is_closed: boolean;
  status: string;
  posted_journals: number;
}

interface FinancialYearRow {
  id: number;
  name: string;
  code: string;
  start_date: string;
  end_date: string;
  is_active: boolean;
  is_closed: boolean;
  status: string;
  periods_count: number;
  journal_count: number;
  created_by_name?: string | null;
  closed_by_name?: string | null;
  periods: FiscalPeriodRow[];
}

export default function FinancialYearsSettingsPage() {
  const queryClient = useQueryClient();
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [createOpen, setCreateOpen] = useState(false);
  const [reopenPeriodId, setReopenPeriodId] = useState<number | null>(null);
  const [reopenReason, setReopenReason] = useState("");
  const [form, setForm] = useState({
    name: "FY 2026-2027",
    code: "FY2026-27",
    start_date: "2026-07-01",
    end_date: "2027-06-30",
    is_active: false,
  });

  const { data: years = [], isLoading } = useQuery({
    queryKey: ["financial-years"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<FinancialYearRow[]>>("/core/financial-years");
      return data.data ?? [];
    },
  });

  const selected = years.find((y) => y.id === selectedId) ?? years[0] ?? null;

  const invalidate = () => queryClient.invalidateQueries({ queryKey: ["financial-years"] });

  const createMutation = useMutation({
    mutationFn: async () => {
      const { data } = await api.post("/core/financial-years", form);
      return data;
    },
    onSuccess: () => {
      toast.success("Financial year created with monthly periods");
      setCreateOpen(false);
      invalidate();
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Could not create financial year")),
  });

  const activateMutation = useMutation({
    mutationFn: (id: number) => api.post(`/core/financial-years/${id}/activate`),
    onSuccess: () => {
      toast.success("Financial year activated");
      invalidate();
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Could not activate")),
  });

  const deactivateMutation = useMutation({
    mutationFn: (id: number) => api.post(`/core/financial-years/${id}/deactivate`),
    onSuccess: () => {
      toast.success("Financial year deactivated");
      invalidate();
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Could not deactivate")),
  });

  const generateMutation = useMutation({
    mutationFn: (id: number) => api.post(`/core/financial-years/${id}/generate-periods`),
    onSuccess: () => {
      toast.success("Periods generated / ensured");
      invalidate();
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Could not generate periods")),
  });

  const closePeriodMutation = useMutation({
    mutationFn: (id: number) => api.post(`/core/fiscal-periods/${id}/close`),
    onSuccess: () => {
      toast.success("Period closed");
      invalidate();
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Could not close period")),
  });

  const reopenPeriodMutation = useMutation({
    mutationFn: ({ id, reason }: { id: number; reason: string }) =>
      api.post(`/core/fiscal-periods/${id}/reopen`, { reason }),
    onSuccess: () => {
      toast.success("Period reopened");
      setReopenPeriodId(null);
      setReopenReason("");
      invalidate();
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Could not reopen period")),
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Financial Years & Periods"
        description="Configure active financial years and monthly accounting periods required for invoice posting."
      >
        <div className="flex gap-2">
          <Button variant="outline" asChild>
            <Link href="/accounting/settings">Account mappings</Link>
          </Button>
          <PermissionGate permission="core.financial-years.create">
            <Button onClick={() => setCreateOpen(true)}>Create financial year</Button>
          </PermissionGate>
        </div>
      </PageHeader>

      <Card>
        <CardHeader>
          <CardTitle className="text-base">Financial years</CardTitle>
        </CardHeader>
        <CardContent>
          {isLoading ? (
            <p className="text-sm text-muted-foreground">Loading…</p>
          ) : years.length === 0 ? (
            <p className="text-sm text-muted-foreground">
              No financial years configured. Create FY 2026–2027 (1 Jul 2026 – 30 Jun 2027) for Bangladesh
              fiscal convention, then activate it before posting July 2026 invoices.
            </p>
          ) : (
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Name</TableHead>
                  <TableHead>Start</TableHead>
                  <TableHead>End</TableHead>
                  <TableHead>Status</TableHead>
                  <TableHead>Active</TableHead>
                  <TableHead>Periods</TableHead>
                  <TableHead>Created by</TableHead>
                  <TableHead>Actions</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {years.map((year) => (
                  <TableRow
                    key={year.id}
                    className={selected?.id === year.id ? "bg-muted/40" : undefined}
                    onClick={() => setSelectedId(year.id)}
                  >
                    <TableCell className="font-medium">{year.name}</TableCell>
                    <TableCell>{formatDate(year.start_date)}</TableCell>
                    <TableCell>{formatDate(year.end_date)}</TableCell>
                    <TableCell className="capitalize">{year.status}</TableCell>
                    <TableCell>{year.is_active ? "Yes" : "No"}</TableCell>
                    <TableCell>{year.periods_count}</TableCell>
                    <TableCell>{year.created_by_name ?? "—"}</TableCell>
                    <TableCell>
                      <div className="flex flex-wrap gap-1" onClick={(e) => e.stopPropagation()}>
                        <PermissionGate permission="core.financial-years.update">
                          {!year.is_active && !year.is_closed && (
                            <Button
                              size="sm"
                              variant="outline"
                              onClick={() => activateMutation.mutate(year.id)}
                            >
                              Activate
                            </Button>
                          )}
                          {year.is_active && (
                            <Button
                              size="sm"
                              variant="outline"
                              onClick={() => deactivateMutation.mutate(year.id)}
                            >
                              Deactivate
                            </Button>
                          )}
                          <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => generateMutation.mutate(year.id)}
                          >
                            Generate periods
                          </Button>
                        </PermissionGate>
                      </div>
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}
        </CardContent>
      </Card>

      {selected && (
        <Card>
          <CardHeader>
            <CardTitle className="text-base">
              Periods — {selected.name}
              <span className="ml-2 text-sm font-normal text-muted-foreground">
                {selected.journal_count} journal(s) in year
              </span>
            </CardTitle>
          </CardHeader>
          <CardContent>
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Period</TableHead>
                  <TableHead>Start</TableHead>
                  <TableHead>End</TableHead>
                  <TableHead>Status</TableHead>
                  <TableHead>Posted journals</TableHead>
                  <TableHead>Actions</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {(selected.periods ?? []).map((period) => (
                  <TableRow key={period.id}>
                    <TableCell>{period.name}</TableCell>
                    <TableCell>{formatDate(period.start_date)}</TableCell>
                    <TableCell>{formatDate(period.end_date)}</TableCell>
                    <TableCell className="capitalize">
                      {period.is_closed ? "closed / locked" : "open"}
                    </TableCell>
                    <TableCell>{period.posted_journals}</TableCell>
                    <TableCell>
                      <PermissionGate permission="core.financial-years.update">
                        {!period.is_closed ? (
                          <Button
                            size="sm"
                            variant="outline"
                            onClick={() => closePeriodMutation.mutate(period.id)}
                          >
                            Close
                          </Button>
                        ) : (
                          <Button
                            size="sm"
                            variant="outline"
                            onClick={() => {
                              setReopenPeriodId(period.id);
                              setReopenReason("");
                            }}
                          >
                            Reopen…
                          </Button>
                        )}
                      </PermissionGate>
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </CardContent>
        </Card>
      )}

      <Dialog open={createOpen} onOpenChange={setCreateOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Create financial year</DialogTitle>
          </DialogHeader>
          <div className="grid gap-3">
            <div>
              <Label>Name</Label>
              <Input
                value={form.name}
                onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))}
              />
            </div>
            <div>
              <Label>Code</Label>
              <Input
                value={form.code}
                onChange={(e) => setForm((f) => ({ ...f, code: e.target.value }))}
              />
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <Label>Start date</Label>
                <Input
                  type="date"
                  value={form.start_date}
                  onChange={(e) => setForm((f) => ({ ...f, start_date: e.target.value }))}
                />
              </div>
              <div>
                <Label>End date</Label>
                <Input
                  type="date"
                  value={form.end_date}
                  onChange={(e) => setForm((f) => ({ ...f, end_date: e.target.value }))}
                />
              </div>
            </div>
            <label className="flex items-center gap-2 text-sm">
              <input
                type="checkbox"
                checked={form.is_active}
                onChange={(e) => setForm((f) => ({ ...f, is_active: e.target.checked }))}
              />
              Activate immediately (refused if another year is already active)
            </label>
            <p className="text-xs text-muted-foreground">
              Overlapping years are rejected. Creating a year does not silently deactivate others.
              Monthly periods are generated automatically.
            </p>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setCreateOpen(false)}>
              Cancel
            </Button>
            <Button onClick={() => createMutation.mutate()} disabled={createMutation.isPending}>
              Create
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={reopenPeriodId !== null} onOpenChange={(o) => !o && setReopenPeriodId(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Reopen fiscal period</DialogTitle>
          </DialogHeader>
          <div>
            <Label>Audit reason</Label>
            <Textarea
              value={reopenReason}
              onChange={(e) => setReopenReason(e.target.value)}
              placeholder="Why is this period being reopened?"
            />
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setReopenPeriodId(null)}>
              Cancel
            </Button>
            <Button
              disabled={!reopenReason.trim() || reopenPeriodMutation.isPending}
              onClick={() =>
                reopenPeriodId &&
                reopenPeriodMutation.mutate({ id: reopenPeriodId, reason: reopenReason.trim() })
              }
            >
              Reopen period
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
