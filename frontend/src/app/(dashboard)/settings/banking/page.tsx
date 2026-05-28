"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useEffect, useState } from "react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { useCanPerformAction } from "@/hooks/use-can-action";
import type { ApiSuccessResponse } from "@/types/api";

interface BankingSettings {
  bank_name?: string;
  branch?: string;
  account_name?: string;
  account_number?: string;
  routing_number?: string;
  swift_code?: string;
  mobile_banking?: string;
}

const FIELDS: { key: keyof BankingSettings; label: string }[] = [
  { key: "bank_name", label: "Bank name" },
  { key: "branch", label: "Branch" },
  { key: "account_name", label: "Account name" },
  { key: "account_number", label: "Account number" },
  { key: "routing_number", label: "Routing number" },
  { key: "swift_code", label: "SWIFT code" },
  { key: "mobile_banking", label: "Mobile banking details" },
];

export default function BankingSettingsPage() {
  const queryClient = useQueryClient();
  const canEdit = useCanPerformAction(ACTION_PERMISSIONS.settings.financial);
  const [form, setForm] = useState<BankingSettings>({});

  const { data, isLoading } = useQuery({
    queryKey: ["company-settings"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<{ settings: Record<string, BankingSettings> }>>(
        "/company"
      );
      return res.data;
    },
  });

  useEffect(() => {
    if (data?.settings?.banking) {
      setForm(data.settings.banking);
    }
  }, [data]);

  const saveMutation = useMutation({
    mutationFn: async () => {
      await api.put("/company/settings", { group: "banking", settings: form });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["company-settings"] });
      toast.success("Banking details saved");
    },
    onError: () => toast.error("Failed to save banking details"),
  });

  if (isLoading) return <div className="p-6">Loading…</div>;

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Banking details"
        description="Payment information shown on quotations, proposals, and invoices"
      />

      {!canEdit && (
        <p className="text-sm text-muted-foreground">You have read-only access to banking settings.</p>
      )}

      <Card className="max-w-2xl">
        <CardHeader>
          <CardTitle>Company bank accounts</CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          {FIELDS.map(({ key, label }) => (
            <div key={key} className="space-y-2">
              <Label>{label}</Label>
              <Input
                value={form[key] ?? ""}
                disabled={!canEdit}
                onChange={(e) => setForm({ ...form, [key]: e.target.value })}
              />
            </div>
          ))}
        </CardContent>
      </Card>

      <PermissionGate action={ACTION_PERMISSIONS.settings.financial}>
        <Button
          className="w-fit bg-emerald-600"
          onClick={() => saveMutation.mutate()}
          disabled={saveMutation.isPending}
        >
          Save banking details
        </Button>
      </PermissionGate>

      <p className="text-xs text-muted-foreground">
        <Link href="/settings" className="text-emerald-600 hover:underline">
          Back to settings
        </Link>
        {" · "}
        These details merge with the quotation PDF template and appear on proposal page 2.
      </p>
    </div>
  );
}
