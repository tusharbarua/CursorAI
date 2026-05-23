"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useParams, useRouter } from "next/navigation";
import {
  ArrowDown,
  ArrowUp,
  Check,
  Download,
  Mail,
  Plus,
  Send,
  Trash2,
  X,
} from "lucide-react";
import { useEffect, useState } from "react";
import { toast } from "sonner";
import { ApprovalTimeline } from "@/components/quotations/approval-timeline";
import { PdfPreview } from "@/components/quotations/pdf-preview";
import { QuotationStatusBadge } from "@/components/quotations/quotation-status-badge";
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
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { useCanPerformAction } from "@/hooks/use-can-action";
import { fetchQuotationPdfBlob, openPdfBlob } from "@/lib/quotation-api";
import { formatBdt } from "@/lib/format";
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
  const id = Number(params.id);
  const queryClient = useQueryClient();
  const [tab, setTab] = useState("builder");
  const [emailOpen, setEmailOpen] = useState(false);
  const [emailTo, setEmailTo] = useState("");
  const [approveOpen, setApproveOpen] = useState(false);
  const [approveComment, setApproveComment] = useState("");
  const [approveLevel, setApproveLevel] = useState("internal");
  const canUpdateQuotation = useCanPerformAction(ACTION_PERMISSIONS.quotation.update);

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

  useEffect(() => {
    if (quotation) {
      setForm({
        customer_id: quotation.customer_id,
        title: quotation.title,
        contact_person: quotation.contact_person,
        project_location: quotation.project_location,
        quotation_date: quotation.quotation_date,
        valid_until: quotation.valid_until,
        discount_amount: quotation.discount_amount,
        vat_rate: quotation.vat_rate,
        vat_inclusive: quotation.vat_inclusive,
        capacity_kw: quotation.capacity_kw,
        quotation_template_id: quotation.quotation_template_id,
        quotation_terms_id: quotation.quotation_terms_id,
        custom_terms_html: quotation.custom_terms_html,
        internal_notes: quotation.internal_notes,
        customer_notes: quotation.customer_notes,
      });
      setLines(quotation.lines ?? []);
      setSolar(quotation.solar_summary ?? {});
      setEmailTo(quotation.customer?.email ?? "");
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
      toast.success("Quotation saved");
    },
    onError: () => toast.error("Save failed"),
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

  const convertProjectMutation = useMutation({
    mutationFn: () => api.post(`/sales/quotations/${id}/convert-project`),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["quotation", id] });
      toast.success("Converted to project");
    },
  });

  const downloadPdf = async () => {
    const blob = await fetchQuotationPdfBlob(id, true);
    openPdfBlob(blob, `${quotation?.quotation_number}.pdf`);
  };

  const addLine = () =>
    setLines([
      ...lines,
      { description: "", quantity: 1, unit: "pcs", unit_price: 0, vat_rate: form.vat_rate ?? 15 },
    ]);

  const moveLine = (index: number, dir: -1 | 1) => {
    const next = [...lines];
    const target = index + dir;
    if (target < 0 || target >= next.length) return;
    [next[index], next[target]] = [next[target], next[index]];
    setLines(next);
  };

  const updateLine = (index: number, patch: Partial<QuotationLine>) => {
    const next = [...lines];
    next[index] = { ...next[index], ...patch };
    setLines(next);
  };

  const removeLine = (index: number) => setLines(lines.filter((_, i) => i !== index));

  const editable =
    (quotation?.status === "draft" || quotation?.status === "rejected") && canUpdateQuotation;

  if (isLoading || !quotation) {
    return <div className="p-6 text-muted-foreground">Loading quotation…</div>;
  }

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title={quotation.quotation_number}
        description={quotation.title ?? "Solar EPC quotation"}
      >
        <div className="flex flex-wrap gap-2">
          <QuotationStatusBadge status={quotation.status} />
          {editable && (
            <Button onClick={() => saveMutation.mutate()} disabled={saveMutation.isPending}>
              Save
            </Button>
          )}
          <Button variant="outline" onClick={downloadPdf}>
            <Download className="mr-2 h-4 w-4" />
            PDF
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
          {quotation.status === "approved" && (
            <>
              <PermissionGate action={ACTION_PERMISSIONS.quotation.convert}>
                <Button variant="outline" onClick={() => convertInvoiceMutation.mutate()}>
                  To invoice
                </Button>
              </PermissionGate>
              <PermissionGate action={ACTION_PERMISSIONS.quotation.convert}>
                <Button variant="outline" onClick={() => convertProjectMutation.mutate()}>
                  To project
                </Button>
              </PermissionGate>
            </>
          )}
        </div>
      </PageHeader>

      <div className="grid gap-4 md:grid-cols-4">
        <Card>
          <CardHeader className="pb-2"><CardTitle className="text-sm text-muted-foreground">Subtotal</CardTitle></CardHeader>
          <CardContent className="text-xl font-semibold">{formatBdt(quotation.subtotal)}</CardContent>
        </Card>
        <Card>
          <CardHeader className="pb-2"><CardTitle className="text-sm text-muted-foreground">VAT (15%)</CardTitle></CardHeader>
          <CardContent className="text-xl font-semibold">{formatBdt(quotation.vat_amount)}</CardContent>
        </Card>
        <Card>
          <CardHeader className="pb-2"><CardTitle className="text-sm text-muted-foreground">Discount</CardTitle></CardHeader>
          <CardContent className="text-xl font-semibold">{formatBdt(quotation.discount_amount)}</CardContent>
        </Card>
        <Card className="border-emerald-500/30 bg-emerald-500/5">
          <CardHeader className="pb-2"><CardTitle className="text-sm text-emerald-700">Grand total</CardTitle></CardHeader>
          <CardContent className="text-2xl font-bold text-emerald-700">{formatBdt(quotation.total_amount)}</CardContent>
        </Card>
      </div>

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
                    <Input type="date" value={form.quotation_date ?? ""} disabled={!editable} onChange={(e) => setForm({ ...form, quotation_date: e.target.value })} />
                  </div>
                  <div className="space-y-2">
                    <Label>Valid until</Label>
                    <Input type="date" value={form.valid_until ?? ""} disabled={!editable} onChange={(e) => setForm({ ...form, valid_until: e.target.value })} />
                  </div>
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
                <div className="flex items-center gap-2">
                  <input type="checkbox" id="vat_inclusive" checked={form.vat_inclusive ?? false} disabled={!editable} onChange={(e) => setForm({ ...form, vat_inclusive: e.target.checked })} />
                  <Label htmlFor="vat_inclusive">VAT inclusive pricing</Label>
                </div>
              </CardContent>
            </Card>

            <Card>
              <CardHeader><CardTitle>Solar EPC summary</CardTitle></CardHeader>
              <CardContent className="grid gap-3 sm:grid-cols-2">
                <div className="space-y-2">
                  <Label>Capacity (kWp)</Label>
                  <Input type="number" value={solar.capacity_kw ?? form.capacity_kw ?? ""} disabled={!editable} onChange={(e) => setSolar({ ...solar, capacity_kw: parseFloat(e.target.value) || 0 })} />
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
            <CardHeader className="flex flex-row items-center justify-between">
              <CardTitle>Line items</CardTitle>
              {editable && (
                <Button size="sm" variant="outline" onClick={addLine}>
                  <Plus className="mr-1 h-4 w-4" /> Add line
                </Button>
              )}
            </CardHeader>
            <CardContent className="space-y-3">
              {lines.map((line, index) => (
                <div key={index} className="grid grid-cols-12 gap-2 rounded-lg border p-3">
                  <div className="col-span-4">
                    <Input placeholder="Description" value={line.description} disabled={!editable} onChange={(e) => updateLine(index, { description: e.target.value })} />
                  </div>
                  <div className="col-span-1">
                    <Input type="number" placeholder="Qty" value={line.quantity} disabled={!editable} onChange={(e) => updateLine(index, { quantity: parseFloat(e.target.value) || 0 })} />
                  </div>
                  <div className="col-span-1">
                    <Input placeholder="Unit" value={line.unit} disabled={!editable} onChange={(e) => updateLine(index, { unit: e.target.value })} />
                  </div>
                  <div className="col-span-2">
                    <Input type="number" placeholder="Unit price" value={line.unit_price} disabled={!editable} onChange={(e) => updateLine(index, { unit_price: parseFloat(e.target.value) || 0 })} />
                  </div>
                  <div className="col-span-2">
                    <Input type="number" placeholder="Discount" value={line.discount_amount ?? 0} disabled={!editable} onChange={(e) => updateLine(index, { discount_amount: parseFloat(e.target.value) || 0 })} />
                  </div>
                  <div className="col-span-2 flex items-center gap-1">
                    {editable && (
                      <>
                        <Button size="icon" variant="ghost" onClick={() => moveLine(index, -1)}><ArrowUp className="h-4 w-4" /></Button>
                        <Button size="icon" variant="ghost" onClick={() => moveLine(index, 1)}><ArrowDown className="h-4 w-4" /></Button>
                        <Button size="icon" variant="ghost" onClick={() => removeLine(index)}><Trash2 className="h-4 w-4 text-red-500" /></Button>
                      </>
                    )}
                  </div>
                </div>
              ))}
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
        <Link href="/settings/quotation-template" className="text-emerald-600 hover:underline">Edit PDF template</Link>
        {" · "}
        <Link href="/settings/quotation-terms" className="text-emerald-600 hover:underline">Manage T&amp;C</Link>
      </p>
    </div>
  );
}
