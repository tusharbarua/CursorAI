"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useParams, useRouter, useSearchParams } from "next/navigation";
import {
  Check,
  Download,
  Mail,
  Send,
  X,
  ArrowLeft,
} from "lucide-react";
import { useEffect, useMemo, useRef, useState } from "react";
import { toast } from "sonner";
import { QuotationUnsavedDialog } from "@/components/quotations/quotation-unsaved-dialog";
import { ApprovalTimeline } from "@/components/quotations/approval-timeline";
import { PdfPreview } from "@/components/quotations/pdf-preview";
import { ProjectCostingPanel } from "@/components/quotations/project-costing-panel";
import { QuotationLineBuilder } from "@/components/quotations/quotation-line-builder";
import { QuotationStatusBadge } from "@/components/quotations/quotation-status-badge";
import { VatControls } from "@/components/quotations/vat-controls";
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
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { Textarea } from "@/components/ui/textarea";
import { getApiErrorMessage } from "@/lib/api-error";
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { useCanPerformAction, useCanViewQuotationCosting } from "@/hooks/use-can-action";
import { fetchQuotationPdfBlob, openPdfBlob } from "@/lib/quotation-api";
import { formatBdt } from "@/lib/format";
import { QuotationOutcomeActions } from "@/components/quotations/quotation-outcome-actions";
import { useQuotationUnsavedGuard } from "@/hooks/use-quotation-unsaved-guard";
import { applyInstallationPricingToLines, computeCapacityKw } from "@/lib/installation-pricing";
import { serializeQuotationEditorState } from "@/lib/quotation-editor-state";
import { computeQuotationPreviewTotals } from "@/lib/quotation-totals";
import type { ApiSuccessResponse } from "@/types/api";
import type {
  Quotation,
  QuotationFormPayload,
  QuotationLine,
  QuotationTerms,
  QuotationTemplate,
  SolarSummary,
} from "@/types/quotations";

export default function QuotationDetailPage() {
  const params = useParams();
  const router = useRouter();
  const searchParams = useSearchParams();
  const id = Number(params.id);
  const queryClient = useQueryClient();
  const [tab, setTab] = useState("builder");
  const [emailOpen, setEmailOpen] = useState(false);
  const [pdfDownloading, setPdfDownloading] = useState(false);
  const [emailTo, setEmailTo] = useState("");
  const [approveOpen, setApproveOpen] = useState(false);
  const [approveComment, setApproveComment] = useState("");
  const [approveLevel, setApproveLevel] = useState("internal");
  const canUpdateQuotation = useCanPerformAction(ACTION_PERMISSIONS.quotation.update);
  const canViewProjectCosting = useCanViewQuotationCosting();

  const { data: quotation, isLoading } = useQuery({
    queryKey: ["quotation", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<Quotation>>(`/sales/quotations/${id}`);
      return res.data;
    },
  });

  const [form, setForm] = useState<Partial<QuotationFormPayload>>({});
  const [lines, setLines] = useState<QuotationLine[]>([]);
  const [solar, setSolar] = useState<SolarSummary>({});
  const savedSnapshotRef = useRef("");

  useEffect(() => {
    if (quotation) {
      const nextForm = {
        customer_id: quotation.customer_id,
        title: quotation.title,
        contact_person: quotation.contact_person,
        project_location: quotation.project_location,
        quotation_date: quotation.quotation_date,
        valid_until: quotation.valid_until,
        validity_days: quotation.validity_days ?? 20,
        discount_amount: quotation.discount_amount,
        vat_rate: quotation.vat_rate,
        vat_inclusive: quotation.vat_inclusive,
        vat_enabled: quotation.vat_enabled ?? true,
        vat_type: quotation.vat_type,
        capacity_kw: quotation.capacity_kw,
        quotation_template_id: quotation.quotation_template_id,
        quotation_terms_id: quotation.quotation_terms_id,
        custom_terms_html: quotation.custom_terms_html,
        internal_notes: quotation.internal_notes,
        customer_notes: quotation.customer_notes,
      };
      const nextLines = quotation.lines ?? [];
      const nextSolar = quotation.solar_summary ?? {};
      const panelCapacityKw = computeCapacityKw(nextLines, null);
      const resolvedCapacityKw =
        panelCapacityKw > 0
          ? panelCapacityKw
          : Number(nextForm.capacity_kw ?? nextSolar.capacity_kw ?? 0) || 0;
      const pricedLines = applyInstallationPricingToLines(
        nextLines,
        panelCapacityKw > 0 ? panelCapacityKw : resolvedCapacityKw || null
      );
      const syncedForm = { ...nextForm, capacity_kw: resolvedCapacityKw };
      const syncedSolar = { ...nextSolar, capacity_kw: resolvedCapacityKw };
      const rawSnapshot = serializeQuotationEditorState(nextForm, nextLines, nextSolar);
      const syncedSnapshot = serializeQuotationEditorState(syncedForm, pricedLines, syncedSolar);
      setForm(syncedForm);
      setLines(pricedLines);
      setSolar(syncedSolar);
      setEmailTo(quotation.customer?.email ?? quotation.guest_email ?? "");
      savedSnapshotRef.current = rawSnapshot === syncedSnapshot ? syncedSnapshot : rawSnapshot;
    }
  }, [quotation]);

  const { data: templates } = useQuery({
    queryKey: ["quotation-templates"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<QuotationTemplate[]>>("/sales/quotation-templates");
      return data.data;
    },
  });

  const { data: termsList } = useQuery({
    queryKey: ["quotation-terms"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<QuotationTerms[]>>("/sales/quotation-terms");
      return data.data;
    },
  });

  const saveMutation = useMutation({
    mutationFn: async () => {
      await api.put(`/sales/quotations/${id}`, {
        ...form,
        solar_summary: solar,
        lines: lines.map((l, i) => ({ ...l, sort_order: i + 1 })),
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["quotation", id] });
      queryClient.invalidateQueries({ queryKey: ["quotation-costing", id] });
      savedSnapshotRef.current = serializeQuotationEditorState(form, lines, solar);
      toast.success("Quotation saved");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Save failed")),
  });

  const submitMutation = useMutation({
    mutationFn: () => api.post(`/sales/quotations/${id}/submit`, { comments: "Submitted for approval" }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["quotation", id] });
      toast.success("Submitted for review");
    },
  });

  const approveMutation = useMutation({
    mutationFn: () =>
      api.post(`/sales/quotations/${id}/approve`, {
        comments: approveComment,
        approval_level: approveLevel,
      }),
    onSuccess: () => {
      setApproveOpen(false);
      queryClient.invalidateQueries({ queryKey: ["quotation", id] });
      toast.success("Quotation approved");
    },
  });

  const rejectMutation = useMutation({
    mutationFn: () =>
      api.post(`/sales/quotations/${id}/reject`, { comments: approveComment || "Rejected" }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["quotation", id] });
      toast.success("Quotation rejected");
    },
  });

  const emailMutation = useMutation({
    mutationFn: () =>
      api.post(`/sales/quotations/${id}/email`, { email: emailTo, mark_sent: true }),
    onSuccess: () => {
      setEmailOpen(false);
      queryClient.invalidateQueries({ queryKey: ["quotation", id] });
      toast.success("Quotation emailed");
    },
  });

  const convertInvoiceMutation = useMutation({
    mutationFn: () => api.post(`/sales/quotations/${id}/convert-invoice`, { post_journal: false }),
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ["quotation", id] });
      toast.success("Converted to invoice");
      const invoiceId = res.data?.data?.invoice?.id;
      if (invoiceId) {
        router.push(`/sales/invoices/${invoiceId}`);
      }
    },
  });


  const downloadPdf = async () => {
    setPdfDownloading(true);
    try {
      // Reissue only when an issued PDF exists and content was edited (checksum cleared).
      const needsReissue = Boolean(quotation?.issued_pdf_hash) && !quotation?.content_checksum;
      const blob = await fetchQuotationPdfBlob(id, true, { reissue: needsReissue });
      openPdfBlob(blob, `${quotation?.quotation_number}.pdf`);
      if (needsReissue) {
        queryClient.invalidateQueries({ queryKey: ["quotation", id] });
      }
    } catch (err) {
      toast.error(getApiErrorMessage(err, "Failed to download PDF"));
    } finally {
      setPdfDownloading(false);
    }
  };

  const editable =
    (quotation?.status === "draft" || quotation?.status === "rejected") && canUpdateQuotation;

  const isDirty = useMemo(() => {
    if (!editable || !quotation) return false;
    return serializeQuotationEditorState(form, lines, solar) !== savedSnapshotRef.current;
  }, [editable, quotation, form, lines, solar]);

  const {
    dialogOpen: unsavedDialogOpen,
    setDialogOpen: setUnsavedDialogOpen,
    requestNavigation,
    cancelNavigation,
    confirmDiscard,
  } = useQuotationUnsavedGuard(isDirty);

  const computedCapacityKw = useMemo(() => {
    const fromPanels = computeCapacityKw(lines, null);
    if (fromPanels > 0) return fromPanels;
    return Number(form.capacity_kw ?? solar.capacity_kw ?? 0) || 0;
  }, [lines, form.capacity_kw, solar.capacity_kw]);

  useEffect(() => {
    if (!editable || computedCapacityKw <= 0) return;
    setForm((current) =>
      current.capacity_kw === computedCapacityKw
        ? current
        : { ...current, capacity_kw: computedCapacityKw }
    );
    setSolar((current) =>
      current.capacity_kw === computedCapacityKw
        ? current
        : { ...current, capacity_kw: computedCapacityKw }
    );
    setLines((current) => {
      const next = applyInstallationPricingToLines(current, computedCapacityKw);
      return JSON.stringify(next) === JSON.stringify(current) ? current : next;
    });
  }, [computedCapacityKw, editable]);

  const handleSaveFromDialog = async () => {
    await saveMutation.mutateAsync();
    cancelNavigation();
    router.push(backHref);
  };

  const backHref = useMemo(() => {
    const returnTo = searchParams.get("returnTo");
    if (returnTo && returnTo.startsWith("/") && !returnTo.startsWith("//")) {
      return returnTo;
    }
    return "/sales/quotations";
  }, [searchParams]);

  const vatEnabled = form.vat_enabled !== false && form.vat_type !== "exempt";
  const vatLabel = vatEnabled
    ? `VAT (${form.vat_rate ?? quotation?.vat_rate ?? 15}%)`
    : "VAT (none)";

  const previewTotals = useMemo(
    () =>
      computeQuotationPreviewTotals(lines, {
        vatEnabled,
        vatInclusive: form.vat_inclusive === true,
        defaultVatRate: Number(form.vat_rate ?? quotation?.vat_rate ?? 15),
        discountAmount: Number(form.discount_amount ?? 0),
      }),
    [lines, vatEnabled, form.vat_inclusive, form.vat_rate, form.discount_amount, quotation?.vat_rate]
  );

  if (isLoading || !quotation) {
    return <div className="p-6 text-muted-foreground">Loading quotation…</div>;
  }

  const displaySubtotal = editable ? previewTotals.subtotal : quotation.subtotal;
  const displayVat = editable ? previewTotals.vatAmount : quotation.vat_amount;
  const displayTotal = editable ? previewTotals.totalAmount : quotation.total_amount;

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <div className="flex items-start gap-3">
        <Button
          type="button"
          variant="outline"
          size="sm"
          className="mt-1 shrink-0"
          onClick={() => requestNavigation(backHref)}
        >
          <ArrowLeft className="mr-2 h-4 w-4" />
          Back
        </Button>
        <div className="min-w-0 flex-1">
      <PageHeader
        title={quotation.quotation_number}
        description={`${quotation.title ?? "Solar EPC quotation"} · ${quotation.display_customer_name ?? quotation.customer?.name ?? quotation.guest_name ?? "Guest customer"}`}
      >
        <div className="flex flex-wrap gap-2">
          <QuotationStatusBadge status={quotation.status} />
          {editable && (
            <Button onClick={() => saveMutation.mutate()} disabled={saveMutation.isPending}>
              Save
            </Button>
          )}
          <Button variant="outline" onClick={downloadPdf} disabled={pdfDownloading}>
            <Download className="mr-2 h-4 w-4" />
            {pdfDownloading ? "Generating PDF…" : "PDF"}
          </Button>
          <PermissionGate action={ACTION_PERMISSIONS.quotation.email}>
            <Button variant="outline" onClick={() => setEmailOpen(true)}>
              <Mail className="mr-2 h-4 w-4" />
              Email
            </Button>
          </PermissionGate>
          <PermissionGate action={ACTION_PERMISSIONS.quotation.submit}>
            {quotation.status === "draft" && (
              <Button variant="outline" onClick={() => submitMutation.mutate()}>
                <Send className="mr-2 h-4 w-4" />
                Submit
              </Button>
            )}
          </PermissionGate>
          {quotation.status === "under_review" && (
            <>
              <PermissionGate action={ACTION_PERMISSIONS.quotation.approve}>
                <Button className="bg-emerald-600" onClick={() => setApproveOpen(true)}>
                  <Check className="mr-2 h-4 w-4" />
                  Approve
                </Button>
              </PermissionGate>
              <PermissionGate action={ACTION_PERMISSIONS.quotation.reject}>
                <Button variant="destructive" onClick={() => rejectMutation.mutate()}>
                  <X className="mr-2 h-4 w-4" />
                  Reject
                </Button>
              </PermissionGate>
            </>
          )}
          {["approved", "sent"].includes(quotation.status) && (
            <>
              <PermissionGate action={ACTION_PERMISSIONS.quotation.convert}>
                <Button variant="outline" onClick={() => convertInvoiceMutation.mutate()}>
                  To invoice
                </Button>
              </PermissionGate>
            </>
          )}
        </div>
      </PageHeader>
        </div>
      </div>

      <QuotationOutcomeActions quotationId={id} quotation={quotation} />

      <div className="grid gap-4 md:grid-cols-4">
        <Card>
          <CardHeader className="pb-2"><CardTitle className="text-sm text-muted-foreground">Subtotal</CardTitle></CardHeader>
          <CardContent className="text-xl font-semibold">{formatBdt(displaySubtotal)}</CardContent>
        </Card>
        <Card>
          <CardHeader className="pb-2"><CardTitle className="text-sm text-muted-foreground">{vatLabel}</CardTitle></CardHeader>
          <CardContent className="text-xl font-semibold">{formatBdt(displayVat)}</CardContent>
        </Card>
        <Card>
          <CardHeader className="pb-2"><CardTitle className="text-sm text-muted-foreground">Discount</CardTitle></CardHeader>
          <CardContent className="text-xl font-semibold">{formatBdt(editable ? Number(form.discount_amount ?? 0) : quotation.discount_amount)}</CardContent>
        </Card>
        <Card className="border-emerald-500/30 bg-emerald-500/5">
          <CardHeader className="pb-2"><CardTitle className="text-sm text-emerald-700">Grand total</CardTitle></CardHeader>
          <CardContent className="text-2xl font-bold text-emerald-700">{formatBdt(displayTotal)}</CardContent>
        </Card>
      </div>

      {canViewProjectCosting && quotation && (
        <ProjectCostingPanel
          quotationId={id}
          quotationValue={displayTotal}
          previewLines={lines}
          livePreview={editable}
        />
      )}

      <Tabs value={tab} onValueChange={setTab}>
        <TabsList>
          <TabsTrigger value="builder">Builder</TabsTrigger>
          <TabsTrigger value="preview">PDF preview</TabsTrigger>
          <TabsTrigger value="approval">Approval</TabsTrigger>
        </TabsList>

        <TabsContent value="builder" className="mt-6 space-y-6">
          <div className="grid gap-6 lg:grid-cols-2">
            <Card>
              <CardHeader><CardTitle>Customer & project</CardTitle></CardHeader>
              <CardContent className="grid gap-4">
                <div className="space-y-2">
                  <Label>Title</Label>
                  <Input value={form.title ?? ""} disabled={!editable} onChange={(e) => setForm({ ...form, title: e.target.value })} />
                </div>
                <div className="space-y-2">
                  <Label>Contact person</Label>
                  <Input value={form.contact_person ?? ""} disabled={!editable} onChange={(e) => setForm({ ...form, contact_person: e.target.value })} />
                </div>
                <div className="space-y-2">
                  <Label>Project location</Label>
                  <Input value={form.project_location ?? ""} disabled={!editable} onChange={(e) => setForm({ ...form, project_location: e.target.value })} />
                </div>
                <div className="grid grid-cols-2 gap-4">
                  <div className="space-y-2">
                    <Label>Quotation date</Label>
                    <Input type="date" value={form.quotation_date ?? ""} disabled={!editable} onChange={(e) => {
                      const date = e.target.value;
                      const days = form.validity_days ?? 20;
                      const until = new Date(date);
                      until.setDate(until.getDate() + days);
                      setForm({
                        ...form,
                        quotation_date: date,
                        valid_until: until.toISOString().slice(0, 10),
                      });
                    }} />
                  </div>
                  <div className="space-y-2">
                    <Label>Validity (days)</Label>
                    <Input
                      type="number"
                      min={1}
                      max={365}
                      value={form.validity_days ?? 20}
                      disabled={!editable}
                      onChange={(e) => {
                        const days = parseInt(e.target.value, 10) || 20;
                        const base = form.quotation_date ?? quotation.quotation_date;
                        const until = new Date(base);
                        until.setDate(until.getDate() + days);
                        setForm({
                          ...form,
                          validity_days: days,
                          valid_until: until.toISOString().slice(0, 10),
                        });
                      }}
                    />
                  </div>
                </div>
                <div className="space-y-2">
                  <Label>Valid until (auto-calculated)</Label>
                  <Input type="date" value={form.valid_until ?? ""} disabled className="bg-muted/50" />
                  <p className="text-xs text-muted-foreground">
                    Terms &amp; Conditions validity clause uses {form.validity_days ?? 20} days in the PDF.
                  </p>
                </div>
                <div className="grid grid-cols-2 gap-4">
                  <div className="space-y-2">
                    <Label>PDF template</Label>
                    <Select value={String(form.quotation_template_id ?? "")} disabled={!editable} onValueChange={(v) => setForm({ ...form, quotation_template_id: Number(v) })}>
                      <SelectTrigger><SelectValue placeholder="Template" /></SelectTrigger>
                      <SelectContent>
                        {templates?.map((t) => (
                          <SelectItem key={t.id} value={String(t.id)}>{t.name}</SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                  <div className="space-y-2">
                    <Label>Terms & conditions</Label>
                    <Select value={String(form.quotation_terms_id ?? "")} disabled={!editable} onValueChange={(v) => setForm({ ...form, quotation_terms_id: Number(v) })}>
                      <SelectTrigger><SelectValue placeholder="T&C template" /></SelectTrigger>
                      <SelectContent>
                        {termsList?.map((t) => (
                          <SelectItem key={t.id} value={String(t.id)}>{t.name}</SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                </div>
                <div className="rounded-md bg-muted/40 px-3 py-2 text-sm">
                  <span className="text-muted-foreground">Customer: </span>
                  <span className="font-medium">
                    {quotation.display_customer_name ??
                      quotation.customer?.name ??
                      quotation.guest_name}
                  </span>
                  {quotation.is_guest_customer && (
                    <span className="ml-2 text-xs text-amber-700">(Guest — not in CRM)</span>
                  )}
                </div>
                <VatControls
                  value={form}
                  disabled={!editable}
                  onChange={(patch) => setForm({ ...form, ...patch })}
                />
              </CardContent>
            </Card>

            <Card>
              <CardHeader><CardTitle>Solar EPC summary</CardTitle></CardHeader>
              <CardContent className="grid gap-3 sm:grid-cols-2">
                <div className="space-y-2">
                  <Label>Capacity (kWp)</Label>
                  <Input
                    type="number"
                    value={computedCapacityKw > 0 ? computedCapacityKw : solar.capacity_kw ?? form.capacity_kw ?? ""}
                    disabled={!editable || computedCapacityKw > 0}
                    onChange={(e) => setSolar({ ...solar, capacity_kw: parseFloat(e.target.value) || 0 })}
                  />
                  {computedCapacityKw > 0 && (
                    <p className="text-xs text-muted-foreground">
                      Auto-calculated from solar panel line items.
                    </p>
                  )}
                </div>
                <div className="space-y-2">
                  <Label>Monthly generation (kWh)</Label>
                  <Input type="number" value={solar.monthly_generation_kwh ?? ""} disabled={!editable} onChange={(e) => setSolar({ ...solar, monthly_generation_kwh: parseFloat(e.target.value) || 0 })} />
                </div>
                <div className="space-y-2">
                  <Label>Yearly savings (BDT)</Label>
                  <Input type="number" value={solar.yearly_savings_bdt ?? ""} disabled={!editable} onChange={(e) => setSolar({ ...solar, yearly_savings_bdt: parseFloat(e.target.value) || 0 })} />
                </div>
                <div className="space-y-2">
                  <Label>Payback (years)</Label>
                  <Input type="number" value={solar.payback_years ?? ""} disabled={!editable} onChange={(e) => setSolar({ ...solar, payback_years: parseFloat(e.target.value) || 0 })} />
                </div>
                <div className="space-y-2 sm:col-span-2">
                  <Label>Equipment brands</Label>
                  <Input value={(solar.equipment_brands ?? []).join(", ")} disabled={!editable} onChange={(e) => setSolar({ ...solar, equipment_brands: e.target.value.split(",").map((s) => s.trim()) })} placeholder="Longi, Growatt, …" />
                </div>
              </CardContent>
            </Card>
          </div>

          <Card>
            <CardHeader>
              <CardTitle>Line items</CardTitle>
            </CardHeader>
            <CardContent>
              <QuotationLineBuilder
                lines={lines}
                onChange={setLines}
                editable={!!editable}
                defaultVatRate={form.vat_rate ?? 15}
                vatEnabled={vatEnabled}
                vatInclusive={form.vat_inclusive ?? false}
                capacityKw={computedCapacityKw > 0 ? computedCapacityKw : form.capacity_kw ?? null}
              />
            </CardContent>
          </Card>

          <Card>
            <CardHeader><CardTitle>Notes & custom terms</CardTitle></CardHeader>
            <CardContent className="grid gap-4 lg:grid-cols-2">
              <div className="space-y-2">
                <Label>Customer notes (shown on PDF)</Label>
                <Textarea rows={4} value={form.customer_notes ?? ""} disabled={!editable} onChange={(e) => setForm({ ...form, customer_notes: e.target.value })} />
              </div>
              <div className="space-y-2">
                <Label>Custom terms (HTML supported)</Label>
                <Textarea rows={4} value={form.custom_terms_html ?? ""} disabled={!editable} onChange={(e) => setForm({ ...form, custom_terms_html: e.target.value })} />
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value="preview" className="mt-6">
          <PdfPreview quotationId={id} />
        </TabsContent>

        <TabsContent value="approval" className="mt-6">
          <Card>
            <CardHeader><CardTitle>Approval timeline</CardTitle></CardHeader>
            <CardContent>
              <ApprovalTimeline approvals={quotation.approvals ?? []} />
            </CardContent>
          </Card>
        </TabsContent>
      </Tabs>

      <QuotationUnsavedDialog
        open={unsavedDialogOpen}
        onOpenChange={(open) => {
          if (!open) cancelNavigation();
          else setUnsavedDialogOpen(true);
        }}
        onSave={handleSaveFromDialog}
        onDiscard={confirmDiscard}
        saving={saveMutation.isPending}
      />

      <Dialog open={emailOpen} onOpenChange={setEmailOpen}>
        <DialogContent>
          <DialogHeader><DialogTitle>Email quotation</DialogTitle></DialogHeader>
          <div className="space-y-2">
            <Label>Recipient email</Label>
            <Input type="email" value={emailTo} onChange={(e) => setEmailTo(e.target.value)} />
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setEmailOpen(false)}>Cancel</Button>
            <Button onClick={() => emailMutation.mutate()} disabled={emailMutation.isPending}>Send</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={approveOpen} onOpenChange={setApproveOpen}>
        <DialogContent>
          <DialogHeader><DialogTitle>Approve quotation</DialogTitle></DialogHeader>
          <div className="space-y-4">
            <div className="space-y-2">
              <Label>Approval level</Label>
              <Select value={approveLevel} onValueChange={setApproveLevel}>
                <SelectTrigger><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value="internal">Internal</SelectItem>
                  <SelectItem value="director">Director</SelectItem>
                </SelectContent>
              </Select>
            </div>
            <div className="space-y-2">
              <Label>Comments</Label>
              <Textarea value={approveComment} onChange={(e) => setApproveComment(e.target.value)} />
            </div>
          </div>
          <DialogFooter>
            <Button onClick={() => approveMutation.mutate()} className="bg-emerald-600">Confirm approval</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <p className="text-xs text-muted-foreground">
        Verification code: <span className="font-mono">{quotation.verification_code}</span>
        {" · "}
        <Link href="/settings/banking" className="text-emerald-600 hover:underline">Banking details</Link>
        {" · "}
        <Link href="/settings/quotation-template" className="text-emerald-600 hover:underline">Edit PDF template</Link>
        {" · "}
        <Link href="/settings/quotation-terms" className="text-emerald-600 hover:underline">Manage T&amp;C</Link>
      </p>
    </div>
  );
}
