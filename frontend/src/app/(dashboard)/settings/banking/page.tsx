"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useEffect, useState } from "react";
import { toast } from "sonner";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { useAuthBootstrap } from "@/hooks/use-auth-bootstrap";
import { useCanPerformAction, useIsSuperAdmin } from "@/hooks/use-can-action";
import api from "@/lib/api";
import { getApiErrorMessage } from "@/lib/api-error";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import type { ApiSuccessResponse } from "@/types/api";

interface BankingSettings {
  bank_name?: string;
  branch?: string;
  account_name?: string;
  account_number?: string;
  routing_number?: string;
  swift_code?: string;
}

interface CompanyPayload {
  settings: Record<string, BankingSettings>;
}

const FIELDS: { key: keyof BankingSettings; label: string; required?: boolean }[] = [
  { key: "bank_name", label: "Bank name", required: true },
  { key: "branch", label: "Branch name", required: true },
  { key: "account_name", label: "Account name", required: true },
  { key: "account_number", label: "Account number", required: true },
  { key: "routing_number", label: "Routing number (optional)" },
  { key: "swift_code", label: "SWIFT code (optional)" },
];

export default function BankingSettingsPage() {
  const queryClient = useQueryClient();
  const { isLoading: authLoading } = useAuthBootstrap();
  const isSuperAdmin = useIsSuperAdmin();
  const hasFinancialPermission = useCanPerformAction(ACTION_PERMISSIONS.settings.financial);
  const canEdit = isSuperAdmin || hasFinancialPermission;
  const [form, setForm] = useState<BankingSettings>({});
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  const { data, isLoading, isError, error } = useQuery({
    queryKey: ["company-settings"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<CompanyPayload>>("/core/company");
      return res.data;
    },
  });

  useEffect(() => {
    if (data?.settings?.banking) {
      const banking = data.settings.banking;
      setForm({
        bank_name: banking.bank_name ?? "",
        branch: banking.branch ?? "",
        account_name: banking.account_name ?? "",
        account_number: banking.account_number ?? "",
        routing_number: banking.routing_number ?? "",
        swift_code: banking.swift_code ?? "",
      });
    }
  }, [data]);

  const saveMutation = useMutation({
    mutationFn: async () => {
      const nextErrors: Record<string, string> = {};
      for (const field of FIELDS) {
        if (field.required && !form[field.key]?.trim()) {
          nextErrors[field.key] = `${field.label} is required.`;
        }
      }
      if (Object.keys(nextErrors).length > 0) {
        setFieldErrors(nextErrors);
        throw new Error("Please complete all required banking fields.");
      }
      setFieldErrors({});

      const { data: res } = await api.put<ApiSuccessResponse<BankingSettings>>("/core/company/settings", {
        group: "banking",
        settings: form,
      });
      return res.data;
    },
    onSuccess: (saved) => {
      queryClient.invalidateQueries({ queryKey: ["company-settings"] });
      if (saved && typeof saved === "object") {
        setForm({
          bank_name: saved.bank_name ?? "",
          branch: saved.branch ?? "",
          account_name: saved.account_name ?? "",
          account_number: saved.account_number ?? "",
          routing_number: saved.routing_number ?? "",
          swift_code: saved.swift_code ?? "",
        });
      }
      toast.success("Banking details saved");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to save banking details")),
  });

  if (authLoading || isLoading) return <div className="p-6">Loading banking settings…</div>;

  if (isError) {
    return (
      <div className="p-6 text-sm text-red-700">
        Could not load banking settings: {getApiErrorMessage(error, "Request failed")}
      </div>
    );
  }

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Banking details"
        description="Bank account information shown on quotations, proposals, and invoices"
      />

      {!canEdit && (
        <p className="text-sm text-muted-foreground">You have read-only access to banking settings.</p>
      )}

      <Card className="max-w-2xl">
        <CardHeader>
          <CardTitle>Company bank account</CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          {FIELDS.map(({ key, label }) => (
            <div key={key} className="space-y-2">
              <Label>{label}</Label>
              <Input
                value={form[key] ?? ""}
                disabled={!canEdit}
                onChange={(e) => {
                  setForm({ ...form, [key]: e.target.value });
                  if (fieldErrors[key]) {
                    setFieldErrors((current) => {
                      const next = { ...current };
                      delete next[key];
                      return next;
                    });
                  }
                }}
              />
              {fieldErrors[key] && <p className="text-xs text-red-600">{fieldErrors[key]}</p>}
            </div>
          ))}
        </CardContent>
      </Card>

      {canEdit && (
        <Button
          className="w-fit bg-emerald-600"
          onClick={() => saveMutation.mutate()}
          disabled={saveMutation.isPending}
        >
          {saveMutation.isPending ? "Saving…" : "Save banking details"}
        </Button>
      )}

      <p className="text-xs text-muted-foreground">
        <Link href="/settings" className="text-emerald-600 hover:underline">
          Back to settings
        </Link>
        {" · "}
        These details are loaded dynamically into quotation and invoice PDFs.
      </p>
    </div>
  );
}
