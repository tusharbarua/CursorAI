"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { useCanPerformAction } from "@/hooks/use-can-action";
import type { ApiSuccessResponse } from "@/types/api";
import type { QuotationTemplate } from "@/types/quotations";
import { useEffect, useState } from "react";

export default function QuotationTemplateSettingsPage() {
  const queryClient = useQueryClient();
  const [form, setForm] = useState<Partial<QuotationTemplate>>({});
  const canEditTemplate = useCanPerformAction(ACTION_PERMISSIONS.settings.quotationTemplate);
  const canUploadLogo = useCanPerformAction(ACTION_PERMISSIONS.settings.quotationLogo);

  const { data: templates, isLoading } = useQuery({
    queryKey: ["quotation-templates"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<QuotationTemplate[]>>("/sales/quotation-templates");
      return data.data;
    },
  });

  const defaultTemplate = templates?.find((t) => t.is_default) ?? templates?.[0];

  useEffect(() => {
    if (defaultTemplate) setForm(defaultTemplate);
  }, [defaultTemplate]);

  const saveMutation = useMutation({
    mutationFn: async () => {
      if (!defaultTemplate || !canEditTemplate) return;
      await api.put(`/sales/quotation-templates/${defaultTemplate.id}`, form);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["quotation-templates"] });
      toast.success("Template saved");
    },
  });

  const uploadLogo = async (file: File) => {
    if (!defaultTemplate || !canUploadLogo) return;
    const fd = new FormData();
    fd.append("logo", file);
    await api.post(`/sales/quotation-templates/${defaultTemplate.id}/logo`, fd, {
      headers: { "Content-Type": "multipart/form-data" },
    });
    queryClient.invalidateQueries({ queryKey: ["quotation-templates"] });
    toast.success("Logo uploaded");
  };

  if (isLoading) return <div className="p-6">Loading…</div>;

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Quotation PDF template"
        description="Header, footer, banking, and branding for all quotation PDFs"
      />

      {!canEditTemplate && !canUploadLogo && (
        <p className="text-sm text-muted-foreground">
          You have read-only access to quotation template settings.
        </p>
      )}

      <div className="grid gap-6 lg:grid-cols-2">
        <Card>
          <CardHeader><CardTitle>Header</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <div className="space-y-2">
              <Label>Logo</Label>
              <PermissionGate action={ACTION_PERMISSIONS.settings.quotationLogo}>
                <Input type="file" accept="image/*" onChange={(e) => e.target.files?.[0] && uploadLogo(e.target.files[0])} />
              </PermissionGate>
            </div>
            <div className="space-y-2">
              <Label>Document title</Label>
              <Input value={form.header_title ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, header_title: e.target.value })} />
            </div>
            <div className="space-y-2">
              <Label>Header tagline</Label>
              <Input value={form.header_text ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, header_text: e.target.value })} />
            </div>
            <div className="space-y-2">
              <Label>Office address</Label>
              <Textarea rows={3} value={form.office_address ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, office_address: e.target.value })} />
            </div>
            <div className="grid grid-cols-2 gap-4">
              <div className="space-y-2">
                <Label>Email</Label>
                <Input value={form.email ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, email: e.target.value })} />
              </div>
              <div className="space-y-2">
                <Label>Website</Label>
                <Input value={form.website ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, website: e.target.value })} />
              </div>
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader><CardTitle>Footer</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <div className="space-y-2">
              <Label>Thank you message</Label>
              <Textarea rows={2} value={form.footer_thank_you ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, footer_thank_you: e.target.value })} />
            </div>
            <div className="space-y-2">
              <Label>Payment instructions</Label>
              <Textarea rows={3} value={form.payment_instructions ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, payment_instructions: e.target.value })} />
            </div>
            <div className="space-y-2">
              <Label>Bank name</Label>
              <Input value={(form.bank_details as Record<string, string>)?.bank_name ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, bank_details: { ...(form.bank_details as object), bank_name: e.target.value } })} />
            </div>
            <div className="space-y-2">
              <Label>Account number</Label>
              <Input value={(form.bank_details as Record<string, string>)?.account_number ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, bank_details: { ...(form.bank_details as object), account_number: e.target.value } })} />
            </div>
            <div className="space-y-2">
              <Label>Signature block</Label>
              <Textarea rows={2} value={form.signature_block ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, signature_block: e.target.value })} />
            </div>
            <div className="space-y-2">
              <Label>Warranty notes</Label>
              <Textarea rows={2} value={form.warranty_notes ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, warranty_notes: e.target.value })} />
            </div>
            <div className="space-y-2">
              <Label>Disclaimer</Label>
              <Textarea rows={2} value={form.disclaimer ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, disclaimer: e.target.value })} />
            </div>
          </CardContent>
        </Card>
      </div>

      <PermissionGate action={ACTION_PERMISSIONS.settings.quotationTemplate}>
        <Button className="w-fit bg-emerald-600" onClick={() => saveMutation.mutate()} disabled={saveMutation.isPending}>
          Save template
        </Button>
      </PermissionGate>
    </div>
  );
}
