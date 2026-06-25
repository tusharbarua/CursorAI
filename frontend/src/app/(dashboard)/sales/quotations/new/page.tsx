"use client";

import { useQuery } from "@tanstack/react-query";
import { useRouter } from "next/navigation";
import { useEffect, useMemo, useRef, useState } from "react";
import { AlertCircle, ArrowLeft } from "lucide-react";
import { toast } from "sonner";
import { PermissionGuard } from "@/components/auth/permission-guard";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import api from "@/lib/api";
import { getApiErrorMessage, getApiFieldErrors } from "@/lib/api-error";
import {
  DEFAULT_QUOTATION_VALIDITY_DAYS,
  resolveDefaultValidityDays,
} from "@/lib/quotation-validity";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { Customer } from "@/types/crm";
import type { Quotation, QuotationTemplate } from "@/types/quotations";

export default function NewQuotationPage() {
  const router = useRouter();
  const [mode, setMode] = useState<"crm" | "guest">("crm");
  const [customerId, setCustomerId] = useState("");
  const [guestName, setGuestName] = useState("");
  const [contactPerson, setContactPerson] = useState("");
  const [guestEmail, setGuestEmail] = useState("");
  const [guestPhone, setGuestPhone] = useState("");
  const [guestAddress, setGuestAddress] = useState("");
  const [saveToCrm, setSaveToCrm] = useState(false);
  const [title, setTitle] = useState("");
  const [projectLocation, setProjectLocation] = useState("");
  const [validityDays, setValidityDays] = useState(DEFAULT_QUOTATION_VALIDITY_DAYS);
  const validityInitializedRef = useRef(false);
  const [creating, setCreating] = useState(false);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [submitError, setSubmitError] = useState<string | null>(null);

  const { data: customers, isError: customersError } = useQuery({
    queryKey: ["customers-select"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Customer>>("/sales/customers", {
        params: { per_page: 100 },
      });
      return res.data;
    },
  });

  const { data: templates } = useQuery({
    queryKey: ["quotation-templates-default"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<QuotationTemplate[]>>("/sales/quotation-templates", {
        params: { per_page: 5, is_active: true },
      });
      return res.data;
    },
  });

  const defaultTemplate = useMemo(
    () => templates?.find((t) => t.is_default) ?? templates?.[0],
    [templates]
  );

  const defaultValidity = useMemo(
    () => resolveDefaultValidityDays(defaultTemplate?.styling?.default_validity_days),
    [defaultTemplate]
  );

  useEffect(() => {
    if (!templates || validityInitializedRef.current) return;
    validityInitializedRef.current = true;
    setValidityDays(defaultValidity);
  }, [templates, defaultValidity]);

  const effectiveValidity = validityDays || defaultValidity;

  const createQuotation = async () => {
    setFieldErrors({});
    setSubmitError(null);

    if (mode === "crm" && !customerId) {
      toast.error("Select a customer");
      setFieldErrors({ customer_id: "Please select a customer" });
      return;
    }
    if (mode === "guest" && !guestName.trim()) {
      toast.error("Enter customer or company name");
      setFieldErrors({ guest_name: "Customer name is required for manual quotations" });
      return;
    }

    setCreating(true);
    try {
      const today = new Date().toISOString().slice(0, 10);
      const valid = new Date();
      valid.setDate(valid.getDate() + effectiveValidity);

      const payload: Record<string, unknown> = {
        title: title || "Solar Energy Proposal",
        project_location: projectLocation || undefined,
        quotation_date: today,
        validity_days: effectiveValidity,
        valid_until: valid.toISOString().slice(0, 10),
        vat_rate: 15,
        vat_type: "standard",
        vat_inclusive: false,
        vat_enabled: true,
        currency: "BDT",
        lines: [
          {
            description: "Solar PV system supply, installation & commissioning",
            quantity: 1,
            unit: "system",
            unit_price: 0,
            vat_rate: 15,
            item_type: "service",
          },
        ],
      };

      if (mode === "crm") {
        payload.customer_id = Number(customerId);
      } else {
        payload.guest_name = guestName.trim();
        payload.contact_person = contactPerson.trim() || guestName.trim();
        payload.guest_email = guestEmail.trim() || undefined;
        payload.guest_phone = guestPhone.trim() || undefined;
        payload.guest_address = guestAddress.trim() || undefined;
        payload.is_guest_customer = !saveToCrm;
        payload.save_to_crm = saveToCrm;
      }

      console.info("[quotation-create] payload", payload);

      const { data: res } = await api.post<ApiSuccessResponse<Quotation>>("/sales/quotations", payload);
      toast.success(`Proposal ${res.data.quotation_number} created`);
      router.push(`/sales/quotations/${res.data.id}`);
    } catch (err) {
      const message = getApiErrorMessage(err, "Could not create quotation");
      setFieldErrors(getApiFieldErrors(err));
      setSubmitError(message);
      toast.error(message);
      console.error("[quotation-create] failed", err);
    } finally {
      setCreating(false);
    }
  };

  return (
    <PermissionGuard permission="sales.quotations.create">
      <div className="flex flex-1 flex-col gap-6 p-6">
        <div className="flex items-start gap-3">
          <Button
            type="button"
            variant="outline"
            size="sm"
            className="mt-1 shrink-0"
            onClick={() => router.push("/sales/quotations")}
          >
            <ArrowLeft className="mr-2 h-4 w-4" />
            Back
          </Button>
          <div className="min-w-0 flex-1">
        <PageHeader
          title="New proposal"
          description="Create a quotation for an existing CRM customer or enter customer details manually"
        />
          </div>
        </div>

        <Card className="max-w-2xl">
          <CardHeader>
            <CardTitle>Proposal details</CardTitle>
          </CardHeader>
          <CardContent className="space-y-6">
            <fieldset className="space-y-3">
              <legend className="text-sm font-medium">Customer source</legend>
              <div className="flex flex-col gap-3 sm:flex-row sm:gap-6">
                <label className="flex cursor-pointer items-center gap-2 text-sm">
                  <input
                    type="radio"
                    name="customer_mode"
                    value="crm"
                    checked={mode === "crm"}
                    onChange={() => setMode("crm")}
                    className="h-4 w-4 accent-emerald-600"
                  />
                  Existing customer
                </label>
                <label className="flex cursor-pointer items-center gap-2 text-sm">
                  <input
                    type="radio"
                    name="customer_mode"
                    value="guest"
                    checked={mode === "guest"}
                    onChange={() => setMode("guest")}
                    className="h-4 w-4 accent-emerald-600"
                  />
                  New / manual customer
                </label>
              </div>
            </fieldset>

            {mode === "crm" ? (
              <div className="space-y-2">
                <Label>Customer *</Label>
                <Select value={customerId} onValueChange={setCustomerId}>
                  <SelectTrigger className={fieldErrors.customer_id ? "border-red-500" : ""}>
                    <SelectValue placeholder="Select customer" />
                  </SelectTrigger>
                  <SelectContent>
                    {customers?.map((c) => (
                      <SelectItem key={c.id} value={String(c.id)}>
                        {c.code} — {c.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                {fieldErrors.customer_id && (
                  <p className="text-xs text-red-600">{fieldErrors.customer_id}</p>
                )}
                {customersError && (
                  <p className="text-xs text-red-600">Could not load customers. Refresh and try again.</p>
                )}
              </div>
            ) : (
              <div className="space-y-4 rounded-lg border bg-muted/30 p-4">
                <div className="grid gap-4 sm:grid-cols-2">
                  <div className="space-y-2 sm:col-span-2">
                    <Label>Customer / company name *</Label>
                    <Input
                      value={guestName}
                      onChange={(e) => setGuestName(e.target.value)}
                      className={fieldErrors.guest_name ? "border-red-500" : ""}
                      placeholder="ABC Industries Ltd."
                    />
                    {fieldErrors.guest_name && (
                      <p className="text-xs text-red-600">{fieldErrors.guest_name}</p>
                    )}
                  </div>
                  <div className="space-y-2 sm:col-span-2">
                    <Label>Contact person</Label>
                    <Input
                      value={contactPerson}
                      onChange={(e) => setContactPerson(e.target.value)}
                      placeholder="Name of primary contact"
                    />
                  </div>
                  <div className="space-y-2">
                    <Label>Email</Label>
                    <Input
                      type="email"
                      value={guestEmail}
                      onChange={(e) => setGuestEmail(e.target.value)}
                      className={fieldErrors.guest_email ? "border-red-500" : ""}
                    />
                    {fieldErrors.guest_email && (
                      <p className="text-xs text-red-600">{fieldErrors.guest_email}</p>
                    )}
                  </div>
                  <div className="space-y-2">
                    <Label>Phone</Label>
                    <Input value={guestPhone} onChange={(e) => setGuestPhone(e.target.value)} />
                  </div>
                  <div className="space-y-2 sm:col-span-2">
                    <Label>Address</Label>
                    <Input value={guestAddress} onChange={(e) => setGuestAddress(e.target.value)} />
                  </div>
                </div>
                <div className="flex items-center gap-2">
                  <Checkbox
                    id="save_to_crm"
                    checked={saveToCrm}
                    onCheckedChange={(c) => setSaveToCrm(c === true)}
                  />
                  <Label htmlFor="save_to_crm">Save as new CRM prospect on create</Label>
                </div>
                <p className="text-xs text-muted-foreground">
                  Manual quotations work without a CRM record. PDFs use the entered name and contact details.
                </p>
              </div>
            )}

            <div className="space-y-2">
              <Label>Proposal title</Label>
              <Input
                value={title}
                onChange={(e) => setTitle(e.target.value)}
                placeholder="5kW Rooftop On-Grid Solar Proposal"
              />
            </div>
            <div className="space-y-2">
              <Label>Project location</Label>
              <Input
                value={projectLocation}
                onChange={(e) => setProjectLocation(e.target.value)}
                placeholder="Chittagong EPZ, Bangladesh"
              />
            </div>
            <div className="space-y-2">
              <Label>Proposal validity (days)</Label>
              <Input
                type="number"
                min={1}
                max={365}
                value={validityDays}
                onChange={(e) => setValidityDays(parseInt(e.target.value, 10) || defaultValidity)}
              />
              <p className="text-xs text-muted-foreground">
                Default from template: {defaultValidity} days. Reference number is assigned automatically.
              </p>
            </div>

            {submitError && (
              <div className="flex gap-2 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />
                <div>
                  <p className="font-medium">Could not create quotation</p>
                  <p className="mt-1">{submitError}</p>
                </div>
              </div>
            )}

            <Button
              className="w-full bg-emerald-600 hover:bg-emerald-500"
              disabled={creating}
              onClick={createQuotation}
            >
              {creating ? "Creating…" : "Create & open builder"}
            </Button>
          </CardContent>
        </Card>
      </div>
    </PermissionGuard>
  );
}
