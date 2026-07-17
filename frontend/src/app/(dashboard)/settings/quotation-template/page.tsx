"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { ImageIcon } from "lucide-react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import api from "@/lib/api";
import { getApiErrorMessage } from "@/lib/api-error";
import { DEFAULT_QUOTATION_VALIDITY_DAYS } from "@/lib/quotation-validity";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { useCanPerformAction } from "@/hooks/use-can-action";
import type { ApiSuccessResponse } from "@/types/api";
import type { QuotationTemplate } from "@/types/quotations";
import { useEffect, useState } from "react";

const BANK_FIELDS: { key: string; label: string }[] = [
  { key: "bank_name", label: "Bank name" },
  { key: "branch", label: "Branch name" },
  { key: "account_name", label: "Account name" },
  { key: "account_number", label: "Account number" },
  { key: "routing_number", label: "Routing number (optional)" },
  { key: "swift_code", label: "SWIFT code (optional)" },
];

function ImagePreview({ url, label }: { url?: string | null; label: string }) {
  if (!url) {
    return (
      <div className="flex h-28 items-center justify-center rounded-lg border border-dashed bg-muted/30 text-xs text-muted-foreground">
        <ImageIcon className="mr-2 h-4 w-4" /> No {label} uploaded
      </div>
    );
  }
  return (
    <div className="overflow-hidden rounded-lg border bg-white p-2">
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img src={url} alt={label} className="mx-auto max-h-28 object-contain" />
    </div>
  );
}

export default function QuotationTemplateSettingsPage() {
  const queryClient = useQueryClient();
  const [form, setForm] = useState<Partial<QuotationTemplate>>({});
  const canEditTemplate = useCanPerformAction(ACTION_PERMISSIONS.settings.quotationTemplate);
  const canUploadLogo = useCanPerformAction(ACTION_PERMISSIONS.settings.quotationLogo);

  const { data: templates, isLoading } = useQuery({
    queryKey: ["quotation-templates"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<QuotationTemplate[]>>("/sales/quotation-templates", {
        params: { per_page: 10, is_active: true },
      });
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
      toast.success("Quotation template saved");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to save template")),
  });

  const initializeMutation = useMutation({
    mutationFn: async () => {
      await api.post("/sales/quotation-templates", {
        name: "Alektra Default Solar EPC",
        is_default: true,
        is_active: true,
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["quotation-templates"] });
      toast.success("Quotation template initialized");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to initialize template")),
  });

  const uploadFile = async (endpoint: "logo" | "cover" | "watermark" | "signature", file: File, field: string) => {
    if (!defaultTemplate || !canUploadLogo) return;
    const fd = new FormData();
    fd.append(field, file);
    try {
      await api.post(`/sales/quotation-templates/${defaultTemplate.id}/${endpoint}`, fd, {
        headers: { "Content-Type": "multipart/form-data" },
      });
      queryClient.invalidateQueries({ queryKey: ["quotation-templates"] });
      toast.success(`${field} uploaded`);
    } catch (err) {
      toast.error(getApiErrorMessage(err, `Failed to upload ${field}`));
    }
  };

  const styling = form.styling ?? {};

  if (isLoading) return <div className="p-6">Loading quotation template…</div>;

  if (!defaultTemplate) {
    return (
      <div className="p-6">
        <p className="mb-3 text-muted-foreground">No quotation template found.</p>
        {canEditTemplate && (
          <Button
            className="bg-emerald-600 hover:bg-emerald-500"
            onClick={() => initializeMutation.mutate()}
            disabled={initializeMutation.isPending}
          >
            {initializeMutation.isPending ? "Initializing…" : "Initialize default template"}
          </Button>
        )}
      </div>
    );
  }

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Quotation template"
        description="Branding, cover image, watermark, proposal text, and banking for PDF proposals"
      />

      <div className="grid gap-6 xl:grid-cols-2 2xl:grid-cols-4">
        <Card>
          <CardHeader><CardTitle>Branding &amp; images</CardTitle></CardHeader>
          <CardContent className="space-y-5">
            <div className="space-y-2">
              <Label>Company logo</Label>
              <ImagePreview url={(form as QuotationTemplate & { logo_url?: string }).logo_url} label="logo" />
              <PermissionGate action={ACTION_PERMISSIONS.settings.quotationLogo}>
                <Input type="file" accept="image/*" onChange={(e) => e.target.files?.[0] && uploadFile("logo", e.target.files[0], "logo")} />
              </PermissionGate>
            </div>
            <div className="space-y-2">
              <Label>Watermark logo</Label>
              <ImagePreview url={(form as QuotationTemplate & { watermark_url?: string }).watermark_url} label="watermark" />
              <PermissionGate action={ACTION_PERMISSIONS.settings.quotationLogo}>
                <Input type="file" accept="image/*" onChange={(e) => e.target.files?.[0] && uploadFile("watermark", e.target.files[0], "watermark")} />
              </PermissionGate>
              <p className="text-xs text-muted-foreground">Faint background watermark on all PDF pages. Defaults to company logo.</p>
            </div>
            <div className="space-y-2">
              <Label>Proposal cover image</Label>
              <ImagePreview url={(form as QuotationTemplate & { cover_image_url?: string }).cover_image_url} label="cover" />
              <PermissionGate action={ACTION_PERMISSIONS.settings.quotationLogo}>
                <Input type="file" accept="image/png,image/jpeg,image/gif" onChange={(e) => e.target.files?.[0] && uploadFile("cover", e.target.files[0], "cover")} />
              </PermissionGate>
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader><CardTitle>Cover page settings</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <div className="space-y-2">
              <Label>Prepared by name</Label>
              <Input
                value={styling.prepared_by_name ?? ""}
                disabled={!canEditTemplate}
                onChange={(e) => setForm({ ...form, styling: { ...styling, prepared_by_name: e.target.value } })}
              />
            </div>
            <div className="space-y-2">
              <Label>Prepared by email</Label>
              <Input
                type="email"
                value={styling.prepared_by_email ?? ""}
                disabled={!canEditTemplate}
                onChange={(e) => setForm({ ...form, styling: { ...styling, prepared_by_email: e.target.value } })}
              />
            </div>
            <div className="space-y-2">
              <Label>Signature name</Label>
              <Input
                value={styling.signature_name ?? ""}
                disabled={!canEditTemplate}
                onChange={(e) => setForm({ ...form, styling: { ...styling, signature_name: e.target.value } })}
              />
            </div>
            <div className="space-y-2">
              <Label>Signature title</Label>
              <Input
                value={styling.signature_title ?? ""}
                disabled={!canEditTemplate}
                onChange={(e) => setForm({ ...form, styling: { ...styling, signature_title: e.target.value } })}
              />
            </div>
            <div className="space-y-2">
              <Label>Verification URL base</Label>
              <Input
                value={styling.verification_url_base ?? ""}
                disabled={!canEditTemplate}
                placeholder="https://erp.alektraepc.com/verify/quotation"
                onChange={(e) => setForm({ ...form, styling: { ...styling, verification_url_base: e.target.value } })}
              />
              <p className="text-xs text-muted-foreground">
                QR encodes: base URL + / + quotation verification code
              </p>
            </div>
            <div className="space-y-2">
              <Label>Signature image (cover page)</Label>
              <ImagePreview url={(form as QuotationTemplate & { signature_image_url?: string }).signature_image_url} label="signature" />
              <PermissionGate action={ACTION_PERMISSIONS.settings.quotationLogo}>
                <Input type="file" accept="image/png,image/jpeg,image/gif" onChange={(e) => e.target.files?.[0] && uploadFile("signature", e.target.files[0], "signature")} />
              </PermissionGate>
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader><CardTitle>Proposal content</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <div className="space-y-2">
              <Label>Proposal title</Label>
              <Input value={form.header_title ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, header_title: e.target.value })} />
            </div>
            <div className="space-y-2">
              <Label>Header tagline</Label>
              <Input value={form.header_text ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, header_text: e.target.value })} />
            </div>
            <div className="space-y-2">
              <Label>Welcome message (cover page)</Label>
              <Textarea
                rows={6}
                disabled={!canEditTemplate}
                value={styling.welcome_message ?? ""}
                placeholder="Optional custom welcome letter body. Leave blank to use the standard Alektra proposal letter."
                onChange={(e) => setForm({ ...form, styling: { ...styling, welcome_message: e.target.value } })}
              />
            </div>
            <div className="space-y-2">
              <Label>Default validity (days)</Label>
              <Input
                type="number"
                min={1}
                max={365}
                disabled={!canEditTemplate}
                value={styling.default_validity_days ?? DEFAULT_QUOTATION_VALIDITY_DAYS}
                onChange={(e) =>
                  setForm({
                    ...form,
                    styling: {
                      ...styling,
                      default_validity_days:
                        parseInt(e.target.value, 10) || DEFAULT_QUOTATION_VALIDITY_DAYS,
                    },
                  })
                }
              />
            </div>
            <div className="space-y-2">
              <Label>Footer thank-you text</Label>
              <Textarea rows={2} value={form.footer_thank_you ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, footer_thank_you: e.target.value })} />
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
          <CardHeader><CardTitle>Banking &amp; legal</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            {BANK_FIELDS.map(({ key, label }) => (
              <div key={key} className="space-y-2">
                <Label>{label}</Label>
                <Input
                  value={(form.bank_details as Record<string, string>)?.[key] ?? ""}
                  disabled={!canEditTemplate}
                  onChange={(e) =>
                    setForm({
                      ...form,
                      bank_details: { ...(form.bank_details as object), [key]: e.target.value },
                    })
                  }
                />
              </div>
            ))}
            <div className="space-y-2">
              <Label>Payment instructions</Label>
              <Textarea rows={3} value={form.payment_instructions ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, payment_instructions: e.target.value })} />
            </div>
            <div className="space-y-2">
              <Label>Disclaimer</Label>
              <Textarea rows={2} value={form.disclaimer ?? ""} disabled={!canEditTemplate} onChange={(e) => setForm({ ...form, disclaimer: e.target.value })} />
            </div>
          </CardContent>
        </Card>
      </div>

      <div className="flex flex-wrap items-center gap-3">
        <PermissionGate action={ACTION_PERMISSIONS.settings.quotationTemplate}>
          <Button className="bg-emerald-600" onClick={() => saveMutation.mutate()} disabled={saveMutation.isPending}>
            Save template settings
          </Button>
        </PermissionGate>
        <Link href="/settings/banking" className="text-sm text-emerald-600 hover:underline">
          Extended banking settings
        </Link>
        <Link href="/settings" className="text-sm text-muted-foreground hover:underline">
          Back to settings
        </Link>
      </div>
    </div>
  );
}
