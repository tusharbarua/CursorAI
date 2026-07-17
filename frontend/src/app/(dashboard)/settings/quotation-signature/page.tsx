"use client";

import { useEffect, useRef, useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { ImageIcon } from "lucide-react";
import { toast } from "sonner";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import api from "@/lib/api";
import { getApiErrorMessage } from "@/lib/api-error";
import { useIsSuperAdmin } from "@/hooks/use-can-action";
import type { ApiSuccessResponse } from "@/types/api";
import type { QuotationTemplate } from "@/types/quotations";

const DEFAULT_COMPANY = "ALEKTRA RENEWABLE LTD.";
const DEFAULT_DESIGNATION = "Authorized Signatory";
const DEFAULT_DEPARTMENT = "Sales & Business Development";

function SignaturePreview({ url, label }: { url?: string | null; label: string }) {
  if (!url) {
    return (
      <div className="flex h-32 items-center justify-center rounded-lg border border-dashed bg-muted/30 text-xs text-muted-foreground">
        <ImageIcon className="mr-2 h-4 w-4" /> No {label} uploaded
      </div>
    );
  }

  return (
    <div className="overflow-hidden rounded-lg border bg-white p-3">
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img src={url} alt={label} className="mx-auto max-h-32 object-contain" />
    </div>
  );
}

export default function QuotationSignatureSettingsPage() {
  const queryClient = useQueryClient();
  const fileInputRef = useRef<HTMLInputElement>(null);
  const isSuperAdmin = useIsSuperAdmin();
  const [companyName, setCompanyName] = useState(DEFAULT_COMPANY);
  const [name, setName] = useState("");
  const [designation, setDesignation] = useState(DEFAULT_DESIGNATION);
  const [phone, setPhone] = useState("");
  const [email, setEmail] = useState("");
  const [website, setWebsite] = useState("");
  const [department, setDepartment] = useState(DEFAULT_DEPARTMENT);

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
    if (!defaultTemplate) return;
    const styling = defaultTemplate.styling ?? {};
    setCompanyName(styling.proposal_signature_company_name ?? DEFAULT_COMPANY);
    setName(styling.proposal_signature_name ?? "");
    setDesignation(styling.proposal_signature_designation ?? DEFAULT_DESIGNATION);
    setPhone(styling.proposal_signature_phone ?? "");
    setEmail(styling.proposal_signature_email ?? "");
    setWebsite(styling.proposal_signature_website ?? "");
    setDepartment(styling.proposal_signature_department ?? DEFAULT_DEPARTMENT);
  }, [defaultTemplate]);

  const uploadMutation = useMutation({
    mutationFn: async (file: File) => {
      if (!defaultTemplate) return;
      const fd = new FormData();
      fd.append("signature", file);
      await api.post(`/sales/quotation-templates/${defaultTemplate.id}/proposal-signature`, fd, {
        headers: { "Content-Type": "multipart/form-data" },
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["quotation-templates"] });
      toast.success("Proposal signature uploaded");
      if (fileInputRef.current) fileInputRef.current.value = "";
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to upload signature")),
  });

  const removeMutation = useMutation({
    mutationFn: async () => {
      if (!defaultTemplate) return;
      await api.delete(`/sales/quotation-templates/${defaultTemplate.id}/proposal-signature`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["quotation-templates"] });
      toast.success("Proposal signature removed");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to remove signature")),
  });

  const saveMutation = useMutation({
    mutationFn: async () => {
      if (!defaultTemplate) return;
      await api.put(`/sales/quotation-templates/${defaultTemplate.id}/proposal-signature-settings`, {
        company_name: companyName,
        name: name.trim() || null,
        designation,
        phone: phone.trim() || null,
        email: email.trim() || null,
        website: website.trim() || null,
        department,
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["quotation-templates"] });
      toast.success("Signatory details saved");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to save signatory details")),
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

  const handleFileChange = (file: File | undefined) => {
    if (!file || !isSuperAdmin) return;

    const allowed = ["image/png", "image/jpeg", "image/jpg"];
    if (!allowed.includes(file.type)) {
      toast.error("Use PNG or JPG/JPEG only");
      return;
    }

    if (file.size > 2 * 1024 * 1024) {
      toast.error("Signature image must be 2MB or smaller");
      return;
    }

    uploadMutation.mutate(file);
  };

  if (isLoading) {
    return <div className="p-6 text-muted-foreground">Loading signature settings…</div>;
  }

  if (!defaultTemplate) {
    return (
      <div className="p-6">
        <p className="mb-3 text-muted-foreground">No quotation template found.</p>
        {isSuperAdmin && (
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

  const signatureUrl = (defaultTemplate as QuotationTemplate & { proposal_signature_image_url?: string })
    .proposal_signature_image_url;

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Proposal signature"
        description="Manage the authorized signatory block on quotation and proposal pages (after the cover page). Cover page signature is configured separately."
      />

      {!isSuperAdmin && (
        <p className="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
          Read-only access. Only Super Admin can upload, replace, remove, or edit signatory details.
        </p>
      )}

      <div className="grid gap-6 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle>Signature image</CardTitle>
            <CardDescription>
              Transparent PNG recommended. Minimum 120×40 px. Max 2MB. Used on proposal pages only.
            </CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <SignaturePreview url={signatureUrl} label="proposal signature" />

            {isSuperAdmin && (
              <div className="flex flex-wrap gap-2">
                <Input
                  ref={fileInputRef}
                  type="file"
                  accept="image/png,image/jpeg,image/jpg"
                  className="max-w-sm"
                  disabled={uploadMutation.isPending}
                  onChange={(e) => handleFileChange(e.target.files?.[0])}
                />
                {signatureUrl && (
                  <Button
                    type="button"
                    variant="outline"
                    disabled={removeMutation.isPending}
                    onClick={() => removeMutation.mutate()}
                  >
                    Remove
                  </Button>
                )}
              </div>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Signatory information</CardTitle>
            <CardDescription>Displayed below the company line and signature image in the PDF footer.</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <div className="space-y-2">
              <Label htmlFor="company-name">Company name</Label>
              <Input
                id="company-name"
                value={companyName}
                disabled={!isSuperAdmin}
                onChange={(e) => setCompanyName(e.target.value)}
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="signatory-name">Name</Label>
              <Input
                id="signatory-name"
                value={name}
                disabled={!isSuperAdmin}
                onChange={(e) => setName(e.target.value)}
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="designation">Designation line</Label>
              <Input
                id="designation"
                value={designation}
                disabled={!isSuperAdmin}
                onChange={(e) => setDesignation(e.target.value)}
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="signatory-phone">Phone number</Label>
              <Input
                id="signatory-phone"
                value={phone}
                disabled={!isSuperAdmin}
                onChange={(e) => setPhone(e.target.value)}
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="signatory-email">Email address</Label>
              <Input
                id="signatory-email"
                type="email"
                value={email}
                disabled={!isSuperAdmin}
                onChange={(e) => setEmail(e.target.value)}
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="signatory-website">Website</Label>
              <Input
                id="signatory-website"
                value={website}
                disabled={!isSuperAdmin}
                onChange={(e) => setWebsite(e.target.value)}
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="department">Department line</Label>
              <Input
                id="department"
                value={department}
                disabled={!isSuperAdmin}
                onChange={(e) => setDepartment(e.target.value)}
              />
            </div>

            {isSuperAdmin && (
              <Button
                className="bg-emerald-600 hover:bg-emerald-500"
                onClick={() => saveMutation.mutate()}
                disabled={saveMutation.isPending}
              >
                Save signatory details
              </Button>
            )}
          </CardContent>
        </Card>
      </div>

      <div className="flex flex-wrap gap-3 text-sm">
        <Link href="/settings/quotation-template" className="text-emerald-600 hover:underline">
          Quotation template settings
        </Link>
        <Link href="/settings" className="text-muted-foreground hover:underline">
          Back to settings
        </Link>
      </div>
    </div>
  );
}
