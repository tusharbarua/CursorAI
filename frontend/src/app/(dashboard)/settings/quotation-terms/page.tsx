"use client";

import { useEffect, useMemo, useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowDown, ArrowUp, Edit3, Eye, Plus, Save, Trash2, X } from "lucide-react";
import { toast } from "sonner";
import { PageHeader } from "@/components/shared/page-header";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { useAuthBootstrap } from "@/hooks/use-auth-bootstrap";
import { useAuthStore } from "@/stores/auth-store";
import api from "@/lib/api";
import { getApiErrorMessage } from "@/lib/api-error";
import { previewTermsText } from "@/lib/quotation-terms-preview";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { QuotationTermClause, QuotationTerms } from "@/types/quotations";

const PREVIEW_VALIDITY_DAYS = 30;

function normalizeRoles(roles: unknown): string[] {
  if (!roles) return [];
  if (Array.isArray(roles)) return roles.map((role) => String(role).toLowerCase());
  if (typeof roles === "object") {
    return Object.values(roles as Record<string, unknown>).map((role) => String(role).toLowerCase());
  }
  return [];
}

function canUserEditTerms(user: { roles?: unknown } | null | undefined): boolean {
  return normalizeRoles(user?.roles).includes("super-admin");
}

function isViewerUser(user: { roles?: unknown } | null | undefined): boolean {
  return normalizeRoles(user?.roles).includes("viewer");
}

function emptyClause(sortOrder: number): QuotationTermClause {
  return {
    title: "",
    content: "",
    sort_order: sortOrder,
    is_enabled: true,
  };
}

function cloneTermsState(terms: QuotationTerms) {
  return {
    intro: terms.intro ?? "",
    includeInPdf: terms.include_in_pdf ?? true,
    clauses: [...(terms.clauses ?? [])].sort((a, b) => a.sort_order - b.sort_order),
  };
}

interface TermsEditorProps {
  terms: QuotationTerms;
  canEdit: boolean;
}

function TermsEditor({ terms, canEdit }: TermsEditorProps) {
  const queryClient = useQueryClient();
  const [isEditing, setIsEditing] = useState(false);
  const [intro, setIntro] = useState(terms.intro ?? "");
  const [includeInPdf, setIncludeInPdf] = useState(terms.include_in_pdf ?? true);
  const [clauses, setClauses] = useState<QuotationTermClause[]>(
    [...(terms.clauses ?? [])].sort((a, b) => a.sort_order - b.sort_order)
  );

  const resetFromServer = () => {
    const next = cloneTermsState(terms);
    setIntro(next.intro);
    setIncludeInPdf(next.includeInPdf);
    setClauses(next.clauses);
  };

  useEffect(() => {
    if (!isEditing) {
      resetFromServer();
    }
  }, [terms, isEditing]);

  const saveMutation = useMutation({
    mutationFn: async () => {
      await api.put(`/sales/quotation-terms/${terms.id}`, {
        intro,
        include_in_pdf: includeInPdf,
        clauses: clauses.map((clause, index) => ({
          title: clause.title,
          content: clause.content,
          sort_order: index,
          is_enabled: clause.is_enabled,
        })),
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ["quotation-terms-full"] });
      await queryClient.invalidateQueries({ queryKey: ["quotation-terms"] });
      setIsEditing(false);
      toast.success("Terms & conditions saved");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to save terms")),
  });

  const previewClauses = useMemo(
    () =>
      clauses
        .filter((clause) => clause.is_enabled)
        .map((clause) => ({
          title: clause.title,
          content: previewTermsText(clause.content, PREVIEW_VALIDITY_DAYS),
        })),
    [clauses]
  );

  const updateClause = (index: number, patch: Partial<QuotationTermClause>) => {
    setClauses((current) => current.map((clause, i) => (i === index ? { ...clause, ...patch } : clause)));
  };

  const moveClause = (index: number, direction: -1 | 1) => {
    setClauses((current) => {
      const next = [...current];
      const target = index + direction;
      if (target < 0 || target >= next.length) return current;
      [next[index], next[target]] = [next[target], next[index]];
      return next.map((clause, i) => ({ ...clause, sort_order: i }));
    });
  };

  const removeClause = (index: number) => {
    setClauses((current) => current.filter((_, i) => i !== index).map((clause, i) => ({ ...clause, sort_order: i })));
  };

  const addClause = () => {
    setClauses((current) => [...current, emptyClause(current.length)]);
  };

  const handleCancel = () => {
    resetFromServer();
    setIsEditing(false);
  };

  const fieldsDisabled = !canEdit || !isEditing;

  return (
    <Card>
      <CardHeader className="space-y-4">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div className="space-y-2">
            <div className="flex flex-wrap items-center gap-2">
              <CardTitle>{terms.name}</CardTitle>
              {terms.is_default && <Badge className="bg-emerald-600">Default</Badge>}
              <Badge variant="outline">{terms.category}</Badge>
              {!includeInPdf && <Badge variant="secondary">Excluded from PDF</Badge>}
            </div>
            <p className="text-sm text-muted-foreground">
              Clauses attached to proposals using this terms set. Preview uses {PREVIEW_VALIDITY_DAYS} days for{" "}
              <code className="rounded bg-muted px-1">{"{{VALIDITY_DAYS}}"}</code>.
            </p>
          </div>

          <div className="flex flex-wrap gap-2">
            {canEdit && !isEditing && (
              <Button type="button" onClick={() => setIsEditing(true)}>
                <Edit3 className="mr-1 h-4 w-4" /> Edit
              </Button>
            )}
            {canEdit && isEditing && (
              <>
                <Button type="button" variant="outline" onClick={handleCancel} disabled={saveMutation.isPending}>
                  <X className="mr-1 h-4 w-4" /> Cancel
                </Button>
                <Button type="button" onClick={() => saveMutation.mutate()} disabled={saveMutation.isPending}>
                  <Save className="mr-1 h-4 w-4" />
                  {saveMutation.isPending ? "Saving…" : "Save changes"}
                </Button>
              </>
            )}
          </div>
        </div>

        <div className="flex items-start gap-3 rounded-md border bg-muted/20 p-3">
          <Checkbox
            id={`include-pdf-${terms.id}`}
            checked={includeInPdf}
            disabled={fieldsDisabled}
            onCheckedChange={(checked) => setIncludeInPdf(checked === true)}
          />
          <div className="space-y-1">
            <Label htmlFor={`include-pdf-${terms.id}`} className="font-medium">
              Include Terms &amp; Conditions in Proposal PDF
            </Label>
            <p className="text-xs text-muted-foreground">
              When unchecked, the Terms &amp; Conditions section is omitted from generated proposal PDFs for
              quotations using this terms set.
            </p>
          </div>
        </div>
      </CardHeader>

      <CardContent className="space-y-6">
        <div className="grid gap-6 xl:grid-cols-2">
          <div className="space-y-6">
            <div className="space-y-2">
              <Label>Introduction</Label>
              <Textarea
                rows={4}
                value={intro}
                disabled={fieldsDisabled}
                placeholder="Opening paragraph shown before numbered clauses in the proposal PDF."
                onChange={(e) => setIntro(e.target.value)}
              />
            </div>

            <div className="rounded-md border border-emerald-100 bg-emerald-50/40 px-3 py-2 text-xs text-emerald-900">
              Use <code className="rounded bg-white px-1">{"{{VALIDITY_DAYS}}"}</code> in intro or clause text. It
              renders with each quotation&apos;s validity period in the PDF.
            </div>

            <div className="space-y-4">
              <div className="flex items-center justify-between">
                <Label>Clauses</Label>
                {canEdit && isEditing && (
                  <Button type="button" size="sm" variant="outline" onClick={addClause}>
                    <Plus className="mr-1 h-4 w-4" /> Add clause
                  </Button>
                )}
              </div>

              {clauses.map((clause, index) => (
                <div key={`${terms.id}-clause-${index}`} className="rounded-lg border p-4 space-y-3">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                      <span className="text-xs font-medium text-muted-foreground">#{index + 1}</span>
                      <div className="flex items-center gap-2">
                        <Checkbox
                          checked={clause.is_enabled}
                          disabled={fieldsDisabled}
                          onCheckedChange={(checked) => updateClause(index, { is_enabled: checked === true })}
                        />
                        <span className="text-xs text-muted-foreground">
                          {clause.is_enabled ? "Included in PDF" : "Excluded from PDF"}
                        </span>
                      </div>
                    </div>
                    {canEdit && isEditing && (
                      <div className="flex gap-1">
                        <Button type="button" size="icon" variant="ghost" onClick={() => moveClause(index, -1)}>
                          <ArrowUp className="h-4 w-4" />
                        </Button>
                        <Button type="button" size="icon" variant="ghost" onClick={() => moveClause(index, 1)}>
                          <ArrowDown className="h-4 w-4" />
                        </Button>
                        <Button type="button" size="icon" variant="ghost" onClick={() => removeClause(index)}>
                          <Trash2 className="h-4 w-4 text-red-500" />
                        </Button>
                      </div>
                    )}
                  </div>

                  <div className="space-y-2">
                    <Label className="text-xs">Title</Label>
                    <Input
                      value={clause.title}
                      disabled={fieldsDisabled}
                      placeholder="Clause title"
                      onChange={(e) => updateClause(index, { title: e.target.value })}
                    />
                  </div>

                  <div className="space-y-2">
                    <Label className="text-xs">Content</Label>
                    <Textarea
                      rows={5}
                      value={clause.content}
                      disabled={fieldsDisabled}
                      placeholder={"The proposal is valid for a period of {{VALIDITY_DAYS}} days..."}
                      onChange={(e) => updateClause(index, { content: e.target.value })}
                    />
                  </div>
                </div>
              ))}

              {clauses.length === 0 && (
                <p className="text-sm text-muted-foreground">
                  No clauses yet. Click Edit, then add clauses to populate proposal PDFs.
                </p>
              )}
            </div>
          </div>

          <div className="space-y-3">
            <div className="flex items-center gap-2">
              <Eye className="h-4 w-4 text-emerald-700" />
              <Label className="text-base">PDF preview</Label>
            </div>
            <div className="rounded-lg border bg-white p-4 text-sm shadow-sm">
              {!includeInPdf ? (
                <p className="text-muted-foreground italic">
                  Terms &amp; Conditions section will not appear in proposal PDFs.
                </p>
              ) : (
                <div className="space-y-4 whitespace-pre-wrap text-slate-700">
                  {intro && (
                    <p>{previewTermsText(intro, PREVIEW_VALIDITY_DAYS)}</p>
                  )}
                  {previewClauses.length > 0 ? (
                    <ol className="list-decimal space-y-4 pl-5">
                      {previewClauses.map((clause, index) => (
                        <li key={`preview-${index}`}>
                          {clause.title && <p className="font-semibold text-emerald-900">{clause.title}</p>}
                          {clause.content && <p className="mt-1 text-muted-foreground">{clause.content}</p>}
                        </li>
                      ))}
                    </ol>
                  ) : (
                    <p className="text-muted-foreground italic">No enabled clauses to preview.</p>
                  )}
                </div>
              )}
            </div>
          </div>
        </div>
      </CardContent>
    </Card>
  );
}

export default function QuotationTermsSettingsPage() {
  const queryClient = useQueryClient();
  const { isLoading: authLoading, user: bootstrappedUser } = useAuthBootstrap();
  const storeUser = useAuthStore((s) => s.user);
  const currentUser = bootstrappedUser ?? storeUser;

  const canEdit = !authLoading && canUserEditTerms(currentUser);
  const isViewer = !authLoading && !canEdit && isViewerUser(currentUser);

  const { data: termsList, isLoading, isError, error } = useQuery({
    queryKey: ["quotation-terms-full"],
    queryFn: async () => {
      const { data } = await api.get<PaginatedResponse<QuotationTerms>>("/sales/quotation-terms", {
        params: { per_page: 25 },
      });
      const summaries = data.data ?? [];
      const detailed = await Promise.all(
        summaries.map(async (t) => {
          const { data: d } = await api.get<ApiSuccessResponse<QuotationTerms>>(`/sales/quotation-terms/${t.id}`);
          return d.data;
        })
      );
      return detailed;
    },
  });

  const initializeMutation = useMutation({
    mutationFn: async () => {
      await api.post("/sales/quotation-terms", {
        name: "Standard Solar EPC Terms",
        category: "solar_epc",
        is_default: true,
        is_active: true,
        include_in_pdf: true,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ["quotation-terms-full"] });
      toast.success("Quotation terms initialized");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to initialize terms")),
  });

  if (authLoading || isLoading) {
    return <div className="p-6">Loading proposal terms settings…</div>;
  }

  if (isError) {
    return (
      <div className="p-6 text-sm text-red-700">
        Could not load terms settings: {getApiErrorMessage(error, "Request failed")}
      </div>
    );
  }

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Proposal settings — Terms & conditions"
        description="Manage proposal Terms & Conditions, PDF inclusion, and dynamic validity placeholders."
      />

      {canEdit && (
        <div className="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
          Super Admin access: use <strong>Edit</strong> to modify clauses, toggle PDF inclusion, then <strong>Save changes</strong>.
        </div>
      )}

      {isViewer && (
        <div className="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
          Read-only view. Only super administrators can edit and save proposal terms.
        </div>
      )}

      {termsList?.length ? (
        termsList.map((terms) => <TermsEditor key={terms.id} terms={terms} canEdit={canEdit} />)
      ) : (
        <Card>
          <CardContent className="space-y-3 py-8 text-center text-sm text-muted-foreground">
            <p>No terms sets found for your organization.</p>
            {canEdit && (
              <Button
                className="bg-emerald-600 hover:bg-emerald-500"
                onClick={() => initializeMutation.mutate()}
                disabled={initializeMutation.isPending}
              >
                {initializeMutation.isPending ? "Initializing…" : "Initialize default terms"}
              </Button>
            )}
          </CardContent>
        </Card>
      )}
    </div>
  );
}
