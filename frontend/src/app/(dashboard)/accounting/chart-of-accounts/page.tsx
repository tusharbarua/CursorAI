"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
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
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { formatBdt } from "@/lib/format";
import type { ApiSuccessResponse, ChartOfAccount } from "@/types/api";

function CoaRow({ account, depth = 0 }: { account: ChartOfAccount; depth?: number }) {
  return (
    <>
      <TableRow>
        <TableCell style={{ paddingLeft: `${depth * 20 + 12}px` }} className="font-mono text-sm">
          {account.code}
        </TableCell>
        <TableCell className="font-medium">{account.name}</TableCell>
        <TableCell>
          <Badge variant="outline" className="capitalize">
            {account.root_type}
          </Badge>
        </TableCell>
        <TableCell className="capitalize text-muted-foreground">{account.account_type}</TableCell>
        <TableCell className="text-right tabular-nums">{formatBdt(account.current_balance)}</TableCell>
        <TableCell>
          {account.is_group ? (
            <Badge variant="secondary">Group</Badge>
          ) : account.is_system ? (
            <Badge>System</Badge>
          ) : null}
        </TableCell>
      </TableRow>
      {account.children?.map((child) => (
        <CoaRow key={child.id} account={child} depth={depth + 1} />
      ))}
    </>
  );
}

export default function ChartOfAccountsPage() {
  const queryClient = useQueryClient();
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState({
    code: "",
    name: "",
    root_type: "expense",
    account_type: "other",
    is_group: false,
  });

  const { data, isLoading } = useQuery({
    queryKey: ["chart-of-accounts"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<ChartOfAccount[]>>(
        "/accounting/chart-of-accounts"
      );
      return res.data;
    },
  });

  const createMutation = useMutation({
    mutationFn: async () => {
      await api.post("/accounting/chart-of-accounts", form);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["chart-of-accounts"] });
      toast.success("Account created");
      setOpen(false);
    },
    onError: () => toast.error("Failed to create account"),
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Chart of Accounts"
        description="Bangladesh solar EPC account structure — AR, VAT Payable, Inventory, Revenue"
      >
        <PermissionGate action={ACTION_PERMISSIONS.accounting.coaCreate}>
          <Button onClick={() => setOpen(true)} className="bg-emerald-600 hover:bg-emerald-500">
            <Plus className="mr-2 h-4 w-4" />
            New account
          </Button>
        </PermissionGate>
      </PageHeader>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Code</TableHead>
              <TableHead>Name</TableHead>
              <TableHead>Type</TableHead>
              <TableHead>Sub-type</TableHead>
              <TableHead className="text-right">Balance</TableHead>
              <TableHead />
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">
                  Loading accounts…
                </TableCell>
              </TableRow>
            )}
            {data?.map((account) => (
              <CoaRow key={account.id} account={account} />
            ))}
          </TableBody>
        </Table>
      </div>

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>New account</DialogTitle>
          </DialogHeader>
          <div className="grid gap-4 py-4">
            <div className="grid grid-cols-2 gap-4">
              <div className="space-y-2">
                <Label>Code</Label>
                <Input
                  value={form.code}
                  onChange={(e) => setForm({ ...form, code: e.target.value })}
                  placeholder="6100"
                />
              </div>
              <div className="space-y-2">
                <Label>Name</Label>
                <Input
                  value={form.name}
                  onChange={(e) => setForm({ ...form, name: e.target.value })}
                />
              </div>
            </div>
            <div className="grid grid-cols-2 gap-4">
              <div className="space-y-2">
                <Label>Root type</Label>
                <Select
                  value={form.root_type}
                  onValueChange={(v) => setForm({ ...form, root_type: v })}
                >
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {["asset", "liability", "equity", "income", "expense"].map((t) => (
                      <SelectItem key={t} value={t}>
                        {t}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-2">
                <Label>Account type</Label>
                <Select
                  value={form.account_type}
                  onValueChange={(v) => setForm({ ...form, account_type: v })}
                >
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {[
                      "bank",
                      "cash",
                      "receivable",
                      "payable",
                      "vat_input",
                      "vat_output",
                      "inventory",
                      "cogs",
                      "other",
                    ].map((t) => (
                      <SelectItem key={t} value={t}>
                        {t}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
            </div>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setOpen(false)}>
              Cancel
            </Button>
            <Button
              onClick={() => createMutation.mutate()}
              disabled={createMutation.isPending}
            >
              Create
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
