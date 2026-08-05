"use client";

import { useMutation, useQuery } from "@tanstack/react-query";
import { ArrowLeft, ArrowRight, Check } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { toast } from "sonner";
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
import { Textarea } from "@/components/ui/textarea";
import api from "@/lib/api";
import { getApiErrorMessage, getApiErrorMeta, getApiFieldErrors } from "@/lib/api-error";
import { appendEmployeeFormFields } from "@/lib/employee-form-payload";
import { formatBdt } from "@/lib/format";
import type { ApiSuccessResponse, PaginatedResponse, User } from "@/types/api";
import type { CreateEmployeePayload, Department, Designation, Employee } from "@/types/hr";
import { TEAM_ROLE_OPTIONS } from "@/types/users";

const STEPS = [
  "Personal",
  "Official",
  "Salary",
  "Documents",
  "Account",
  "Review",
] as const;

const LOGIN_ROLE_OPTIONS = TEAM_ROLE_OPTIONS.filter((r) => r.value !== "super-admin");

const EMPTY_FORM: CreateEmployeePayload = {
  first_name: "",
  last_name: "",
  email: "",
  phone: "",
  employment_type: "permanent",
  employment_status: "active",
  is_active: true,
  onboard: true,
  account_mode: "create_login",
  roles: ["engineer"],
};

export default function NewEmployeePage() {
  const router = useRouter();
  const [step, setStep] = useState(0);
  const [form, setForm] = useState<CreateEmployeePayload>(EMPTY_FORM);
  const [photoPreview, setPhotoPreview] = useState<string | null>(null);
  const [draftDocs, setDraftDocs] = useState<Array<{ type: string; file: File; notes?: string }>>([]);
  const [docType, setDocType] = useState("nid");
  const [docNotes, setDocNotes] = useState("");
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [linkGuidance, setLinkGuidance] = useState<string | null>(null);
  const [idempotencyKey] = useState(() =>
    typeof crypto !== "undefined" && "randomUUID" in crypto
      ? crypto.randomUUID()
      : `emp-${Date.now()}-${Math.random().toString(36).slice(2)}`
  );

  const { data: departments } = useQuery({
    queryKey: ["hr-departments-all"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Department>>("/hr/departments", {
        params: { per_page: 100, is_active: true },
      });
      return res.data;
    },
  });

  const { data: designations } = useQuery({
    queryKey: ["hr-designations-all"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Designation>>("/hr/designations", {
        params: { per_page: 100, is_active: true },
      });
      return res.data;
    },
  });

  const { data: managers } = useQuery({
    queryKey: ["hr-employees-managers"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Employee>>("/hr/employees", {
        params: { per_page: 100, is_active: true },
      });
      return res.data;
    },
  });

  const { data: linkableUsers } = useQuery({
    queryKey: ["hr-linkable-users"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<User[]>>("/hr/employees/linkable-users");
      return res.data;
    },
    enabled: form.account_mode === "link_existing",
  });

  const createMutation = useMutation({
    mutationFn: async (payload: CreateEmployeePayload) => {
      const formData = new FormData();
      // Explicit "1"/"0" for booleans (including unchecked = false). Never String(true) → "true".
      appendEmployeeFormFields(
        formData,
        {
          ...payload,
          is_active: payload.is_active ?? true,
          onboard: payload.onboard ?? false,
          account_mode: payload.account_mode ?? "none",
        },
        { skipKeys: ["photo", "password", "password_confirmation"] }
      );

      if (payload.password) {
        formData.append("password", payload.password);
        formData.append("password_confirmation", payload.password_confirmation ?? payload.password);
      }

      if (payload.photo) {
        formData.append("photo", payload.photo);
      }

      draftDocs.forEach((doc, index) => {
        formData.append(`documents[${index}][document_type]`, doc.type);
        formData.append(`documents[${index}][notes]`, doc.notes ?? "");
        formData.append(`documents[${index}][file]`, doc.file);
      });

      const { data: res } = await api.post<ApiSuccessResponse<Employee>>("/hr/employees", formData, {
        headers: {
          "Content-Type": "multipart/form-data",
          "Idempotency-Key": idempotencyKey,
        },
      });
      return res.data;
    },
    onSuccess: (employee) => {
      setFieldErrors({});
      setLinkGuidance(null);
      toast.success("Employee created");
      router.push(`/hr/employees/${employee.id}`);
    },
    onError: (error) => {
      const errors = getApiFieldErrors(error);
      const meta = getApiErrorMeta(error);
      setFieldErrors(errors);

      if (meta.action === "link_existing") {
        setLinkGuidance(
          `A login already exists for this exact email. Switch to “Link Existing User” (user #${meta.user_id ?? ""}). Emails are never auto-suffixed.`
        );
        setField("account_mode", "link_existing");
        if (typeof meta.user_id === "number") {
          setField("user_id", meta.user_id);
        }
        setStep(4);
        toast.error("Use Link Existing User — email was not changed.");
        return;
      }
      if (meta.action === "open_employee" && typeof meta.employee_id === "number") {
        setLinkGuidance(
          `An employee already exists (${String(meta.employee_code ?? "")}). Open that record instead of creating a duplicate.`
        );
        setStep(4);
        toast.error("Employee already exists for this email.");
        return;
      }

      if (errors.is_active || errors.onboard) {
        toast.error("Please correct the highlighted employee fields.");
        setStep(1);
        return;
      }
      if (errors.email || errors.user_id || errors.roles || errors.account_mode || errors.password) {
        setStep(4);
      }
      const correlationId =
        typeof meta.correlation_id === "string" && meta.correlation_id
          ? meta.correlation_id
          : null;
      const failureMessage = correlationId
        ? `Employee creation failed. No new User or Employee record was created. Reference: ${correlationId}`
        : "Employee creation failed. No new User or Employee record was created.";

      if (Object.keys(errors).length > 0) {
        toast.error(getApiErrorMessage(error, failureMessage));
        return;
      }
      toast.error(getApiErrorMessage(error, failureMessage));
    },
  });

  const setField = <K extends keyof CreateEmployeePayload>(key: K, value: CreateEmployeePayload[K]) => {
    setForm((prev) => ({ ...prev, [key]: value }));
    setFieldErrors((prev) => {
      if (!prev[key as string]) return prev;
      const next = { ...prev };
      delete next[key as string];
      return next;
    });
  };

  const numField = (key: keyof CreateEmployeePayload, value: string) => {
    setField(key, value === "" ? undefined : Number(value));
  };

  const filteredDesignations = useMemo(
    () =>
      (designations ?? []).filter(
        (d) => !form.department_id || !d.department_id || d.department_id === form.department_id
      ),
    [designations, form.department_id]
  );

  const canNext =
    step === 0 ? Boolean(form.first_name?.trim() && form.photo) : true;

  const submit = () => {
    if (createMutation.isPending) return;
    const payload: CreateEmployeePayload = {
      ...form,
      department_id: form.department_id || undefined,
      designation_id: form.designation_id || undefined,
      reporting_manager_id: form.reporting_manager_id || undefined,
      user_id: form.account_mode === "link_existing" ? form.user_id || undefined : undefined,
      roles:
        form.account_mode === "create_login" || form.account_mode === "link_existing"
          ? form.roles
          : undefined,
      password: form.account_mode === "create_login" ? form.password : undefined,
      password_confirmation:
        form.account_mode === "create_login" ? form.password_confirmation : undefined,
    };
    createMutation.mutate(payload);
  };

  const addDraftDocument = (file?: File | null) => {
    if (!file) return;
    setDraftDocs((prev) => [...prev, { type: docType, file, notes: docNotes || undefined }]);
    setDocNotes("");
  };

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="New employee"
        description="Six-step onboarding wizard"
      >
        <Button variant="outline" asChild>
          <Link href="/hr/employees">
            <ArrowLeft className="mr-2 h-4 w-4" />
            Back
          </Link>
        </Button>
      </PageHeader>

      <div className="flex flex-wrap gap-2">
        {STEPS.map((label, i) => (
          <div
            key={label}
            className={`flex items-center gap-2 rounded-full px-3 py-1 text-sm ${
              i === step
                ? "bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                : i < step
                  ? "bg-muted text-muted-foreground"
                  : "border text-muted-foreground"
            }`}
          >
            {i < step ? <Check className="h-3 w-3" /> : <span>{i + 1}</span>}
            {label}
          </div>
        ))}
      </div>

      <Card>
        <CardHeader>
          <CardTitle>{STEPS[step]}</CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          {step === 0 && (
            <div className="grid gap-4 sm:grid-cols-2">
              <div className="space-y-2">
                <Label htmlFor="first_name">First name *</Label>
                <Input
                  id="first_name"
                  value={form.first_name}
                  onChange={(e) => setField("first_name", e.target.value)}
                />
              </div>
              <div className="space-y-2">
                <Label htmlFor="last_name">Last name</Label>
                <Input
                  id="last_name"
                  value={form.last_name ?? ""}
                  onChange={(e) => setField("last_name", e.target.value)}
                />
              </div>
              <div className="space-y-2">
                <Label htmlFor="email">Email</Label>
                <Input
                  id="email"
                  type="email"
                  value={form.email ?? ""}
                  onChange={(e) => setField("email", e.target.value)}
                />
              </div>
              <div className="space-y-2">
                <Label htmlFor="phone">Phone</Label>
                <Input
                  id="phone"
                  value={form.phone ?? ""}
                  onChange={(e) => setField("phone", e.target.value)}
                />
              </div>
              <div className="space-y-2">
                <Label htmlFor="photo">Employee photo *</Label>
                <Input
                  id="photo"
                  type="file"
                  accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                  onChange={(e) => {
                    const file = e.target.files?.[0];
                    setField("photo", file ?? undefined);
                    if (file) setPhotoPreview(URL.createObjectURL(file));
                  }}
                />
                <p className="text-xs text-muted-foreground">JPG, JPEG, PNG or WEBP. Max 5MB.</p>
                {photoPreview && (
                  <img src={photoPreview} alt="Preview" className="h-20 w-20 rounded-md object-cover" />
                )}
              </div>
              <div className="space-y-2">
                <Label htmlFor="date_of_birth">Date of birth</Label>
                <Input
                  id="date_of_birth"
                  type="date"
                  value={form.date_of_birth ?? ""}
                  onChange={(e) => setField("date_of_birth", e.target.value)}
                />
              </div>
              <div className="space-y-2">
                <Label htmlFor="gender">Gender</Label>
                <Select
                  value={form.gender ?? ""}
                  onValueChange={(v) => setField("gender", v)}
                >
                  <SelectTrigger id="gender">
                    <SelectValue placeholder="Select" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="male">Male</SelectItem>
                    <SelectItem value="female">Female</SelectItem>
                    <SelectItem value="other">Other</SelectItem>
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-2 sm:col-span-2">
                <Label htmlFor="present_address">Present address</Label>
                <Textarea
                  id="present_address"
                  value={form.present_address ?? ""}
                  onChange={(e) => setField("present_address", e.target.value)}
                />
              </div>
              <div className="space-y-2">
                <Label htmlFor="emergency_contact_name">Emergency contact</Label>
                <Input
                  id="emergency_contact_name"
                  value={form.emergency_contact_name ?? ""}
                  onChange={(e) => setField("emergency_contact_name", e.target.value)}
                />
              </div>
              <div className="space-y-2">
                <Label htmlFor="emergency_contact_phone">Emergency phone</Label>
                <Input
                  id="emergency_contact_phone"
                  value={form.emergency_contact_phone ?? ""}
                  onChange={(e) => setField("emergency_contact_phone", e.target.value)}
                />
              </div>
              <div className="space-y-2">
                <Label htmlFor="nid_number">NID number</Label>
                <Input
                  id="nid_number"
                  value={form.nid_number ?? ""}
                  onChange={(e) => setField("nid_number", e.target.value)}
                />
              </div>
            </div>
          )}

          {step === 1 && (
            <div className="grid gap-4 sm:grid-cols-2">
              <div className="space-y-2">
                <Label htmlFor="employee_code">Employee code</Label>
                <Input
                  id="employee_code"
                  value={form.employee_code ?? ""}
                  onChange={(e) => setField("employee_code", e.target.value)}
                  placeholder="Auto-generated if blank"
                />
              </div>
              <div className="space-y-2">
                <Label htmlFor="join_date">Join date</Label>
                <Input
                  id="join_date"
                  type="date"
                  value={form.join_date ?? ""}
                  onChange={(e) => setField("join_date", e.target.value)}
                />
              </div>
              <div className="space-y-2">
                <Label>Department</Label>
                <Select
                  value={form.department_id ? String(form.department_id) : ""}
                  onValueChange={(v) => {
                    const departmentId = v ? Number(v) : undefined;
                    setField("department_id", departmentId);
                    if (
                      form.designation_id &&
                      !filteredDesignations.some((d) => d.id === form.designation_id && (!departmentId || !d.department_id || d.department_id === departmentId))
                    ) {
                      setField("designation_id", undefined);
                    }
                  }}
                >
                  <SelectTrigger>
                    <SelectValue placeholder={departments ? "Select department" : "Loading departments..."} />
                  </SelectTrigger>
                  <SelectContent>
                    {departments?.map((d) => (
                      <SelectItem key={d.id} value={String(d.id)}>
                        {d.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-2">
                <Label>Designation</Label>
                <Select
                  value={form.designation_id ? String(form.designation_id) : ""}
                  onValueChange={(v) => setField("designation_id", v ? Number(v) : undefined)}
                >
                  <SelectTrigger>
                    <SelectValue
                      placeholder={
                        !designations
                          ? "Loading designations..."
                          : form.department_id
                            ? "Select designation"
                            : "Select designation (all active shown)"
                      }
                    />
                  </SelectTrigger>
                  <SelectContent>
                    {filteredDesignations.map((d) => (
                      <SelectItem key={d.id} value={String(d.id)}>
                        {d.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-2">
                <Label>Reporting manager</Label>
                <Select
                  value={form.reporting_manager_id ? String(form.reporting_manager_id) : "__none__"}
                  onValueChange={(v) =>
                    setField(
                      "reporting_manager_id",
                      !v || v === "__none__" ? undefined : Number(v)
                    )
                  }
                >
                  <SelectTrigger>
                    <SelectValue placeholder="Optional — select by name" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="__none__">No reporting manager</SelectItem>
                    {(managers ?? []).length === 0 ? (
                      <SelectItem value="__empty__" disabled>
                        No active employees available as managers
                      </SelectItem>
                    ) : (
                      managers?.map((m) => (
                        <SelectItem key={m.id} value={String(m.id)}>
                          {m.full_name ?? `${m.first_name} ${m.last_name ?? ""}`.trim()}
                          {m.employee_code ? ` (${m.employee_code})` : ""}
                        </SelectItem>
                      ))
                    )}
                  </SelectContent>
                </Select>
                {fieldErrors.reporting_manager_id && (
                  <p className="text-xs text-destructive">{fieldErrors.reporting_manager_id}</p>
                )}
              </div>
              <div className="space-y-2">
                <Label>Employment type</Label>
                <Select
                  value={form.employment_type ?? "permanent"}
                  onValueChange={(v) => setField("employment_type", v as CreateEmployeePayload["employment_type"])}
                >
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="permanent">Permanent</SelectItem>
                    <SelectItem value="contract">Contract</SelectItem>
                    <SelectItem value="intern">Intern</SelectItem>
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-2">
                <Label htmlFor="work_location">Work location</Label>
                <Input
                  id="work_location"
                  value={form.work_location ?? ""}
                  onChange={(e) => setField("work_location", e.target.value)}
                />
              </div>
              <div className="space-y-2">
                <Label htmlFor="branch_office">Branch office</Label>
                <Input
                  id="branch_office"
                  value={form.branch_office ?? ""}
                  onChange={(e) => setField("branch_office", e.target.value)}
                />
              </div>
              <div className="space-y-3 sm:col-span-2">
                <div className="flex items-start gap-3 rounded-md border p-3">
                  <Checkbox
                    id="is_active"
                    checked={form.is_active !== false}
                    onCheckedChange={(checked) => setField("is_active", checked === true)}
                  />
                  <div className="space-y-1">
                    <Label htmlFor="is_active">Active</Label>
                    <p className="text-xs text-muted-foreground">
                      New employees are active by default. Uncheck to create as inactive.
                    </p>
                    {fieldErrors.is_active && (
                      <p className="text-xs text-destructive">{fieldErrors.is_active}</p>
                    )}
                  </div>
                </div>
                <div className="flex items-start gap-3 rounded-md border p-3">
                  <Checkbox
                    id="onboard"
                    checked={form.onboard === true}
                    onCheckedChange={(checked) => setField("onboard", checked === true)}
                  />
                  <div className="space-y-1">
                    <Label htmlFor="onboard">Onboard</Label>
                    <p className="text-xs text-muted-foreground">
                      Record onboarding lifecycle event and notify when checked. Not forced when unchecked.
                    </p>
                    {fieldErrors.onboard && (
                      <p className="text-xs text-destructive">{fieldErrors.onboard}</p>
                    )}
                  </div>
                </div>
              </div>
            </div>
          )}

          {step === 2 && (
            <div className="grid gap-4 sm:grid-cols-2">
              {(
                [
                  ["basic_salary", "Basic salary"],
                  ["house_rent", "House rent"],
                  ["medical_allowance", "Medical allowance"],
                  ["transport_allowance", "Transport allowance"],
                  ["mobile_allowance", "Mobile allowance"],
                  ["other_allowance", "Other allowance"],
                  ["gross_salary", "Gross salary"],
                  ["provident_fund", "Provident fund"],
                  ["tax_deduction", "Tax deduction"],
                  ["other_deduction", "Other deduction"],
                  ["net_salary", "Net salary"],
                ] as const
              ).map(([key, label]) => (
                <div key={key} className="space-y-2">
                  <Label htmlFor={key}>{label}</Label>
                  <Input
                    id={key}
                    type="number"
                    min={0}
                    step="0.01"
                    value={form[key] ?? ""}
                    onChange={(e) => numField(key, e.target.value)}
                  />
                </div>
              ))}
            </div>
          )}

          {step === 3 && (
            <div className="space-y-4">
              <div className="grid gap-4 sm:grid-cols-3">
                <div className="space-y-2">
                  <Label>Document type</Label>
                  <Select value={docType} onValueChange={setDocType}>
                    <SelectTrigger><SelectValue /></SelectTrigger>
                    <SelectContent>
                      {["nid","passport","cv","appointment_letter","contract","educational_certificate","experience_certificate","salary_revision_letter","warning_letter","clearance_document","other"].map((type) => (
                        <SelectItem key={type} value={type}>{type.replace(/_/g, " ")}</SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>
                <div className="space-y-2 sm:col-span-2">
                  <Label>Notes</Label>
                  <Input value={docNotes} onChange={(e) => setDocNotes(e.target.value)} />
                </div>
              </div>
              <Input
                type="file"
                onChange={(e) => addDraftDocument(e.target.files?.[0])}
              />
              <div className="space-y-2 text-sm">
                {draftDocs.length === 0 ? (
                  <p className="text-muted-foreground">No documents selected yet.</p>
                ) : (
                  draftDocs.map((doc, idx) => (
                    <div key={`${doc.type}-${idx}`} className="rounded border px-3 py-2">
                      <span className="font-medium">{doc.type.replace(/_/g, " ")}</span> - {doc.file.name}
                    </div>
                  ))
                )}
              </div>
            </div>
          )}

          {step === 4 && (
            <div className="max-w-xl space-y-4">
              <div className="space-y-2">
                <Label>Account option</Label>
                <Select
                  value={form.account_mode ?? "create_login"}
                  onValueChange={(v) => {
                    setField("account_mode", v as CreateEmployeePayload["account_mode"]);
                    setLinkGuidance(null);
                    if (v !== "link_existing") setField("user_id", undefined);
                    if (v !== "create_login") {
                      setField("password", undefined);
                      setField("password_confirmation", undefined);
                    }
                  }}
                >
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="create_login">Create New Login (exact email)</SelectItem>
                    <SelectItem value="link_existing">Link Existing User</SelectItem>
                    <SelectItem value="none">No login (HR record only)</SelectItem>
                  </SelectContent>
                </Select>
              </div>

              {linkGuidance && (
                <div className="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-950">
                  {linkGuidance}
                </div>
              )}

              {form.account_mode === "create_login" && (
                <div className="grid gap-4 sm:grid-cols-2">
                  <div className="space-y-2 sm:col-span-2">
                    <Label>Login email *</Label>
                    <Input
                      type="email"
                      value={form.email ?? ""}
                      onChange={(e) => setField("email", e.target.value)}
                      placeholder="exact.email@alektraepc.com"
                    />
                    <p className="text-xs text-muted-foreground">
                      Exact email only. If it already exists, you will be guided to link — never
                      auto-renamed (no ctg1/ctg2).
                    </p>
                    {fieldErrors.email && (
                      <p className="text-xs text-destructive">{fieldErrors.email}</p>
                    )}
                  </div>
                  <div className="space-y-2">
                    <Label>Role *</Label>
                    <Select
                      value={form.roles?.[0] ?? "engineer"}
                      onValueChange={(role) => setField("roles", [role])}
                    >
                      <SelectTrigger>
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        {LOGIN_ROLE_OPTIONS.map((role) => (
                          <SelectItem key={role.value} value={role.value}>
                            {role.label}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                    {fieldErrors.roles && (
                      <p className="text-xs text-destructive">{fieldErrors.roles}</p>
                    )}
                  </div>
                  <div className="space-y-2">
                    <Label>Temporary password (optional)</Label>
                    <Input
                      type="password"
                      value={form.password ?? ""}
                      onChange={(e) => {
                        setField("password", e.target.value);
                        setField("password_confirmation", e.target.value);
                      }}
                    />
                    <p className="text-xs text-muted-foreground">
                      If omitted, the login stays inactive until User Management sets a password.
                    </p>
                    {fieldErrors.password && (
                      <p className="text-xs text-destructive">{fieldErrors.password}</p>
                    )}
                  </div>
                </div>
              )}

              {form.account_mode === "link_existing" && (
                <div className="space-y-2">
                  <Label>Existing unlinked user *</Label>
                  <Select
                    value={form.user_id ? String(form.user_id) : ""}
                    onValueChange={(v) => setField("user_id", v ? Number(v) : undefined)}
                  >
                    <SelectTrigger>
                      <SelectValue
                        placeholder={
                          linkableUsers
                            ? linkableUsers.length
                              ? "Select user by name / email"
                              : "No unlinked users in this organization"
                            : "Loading…"
                        }
                      />
                    </SelectTrigger>
                    <SelectContent>
                      {(linkableUsers ?? []).map((u) => (
                        <SelectItem key={u.id} value={String(u.id)}>
                          {u.name} · {u.email}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  {fieldErrors.user_id && (
                    <p className="text-xs text-destructive">{fieldErrors.user_id}</p>
                  )}
                  <div className="space-y-2 pt-2">
                    <Label>Role after link (optional)</Label>
                    <Select
                      value={form.roles?.[0] ?? "__keep__"}
                      onValueChange={(role) =>
                        setField("roles", role === "__keep__" ? undefined : [role])
                      }
                    >
                      <SelectTrigger>
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="__keep__">Keep current roles</SelectItem>
                        {LOGIN_ROLE_OPTIONS.map((role) => (
                          <SelectItem key={role.value} value={role.value}>
                            {role.label}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                </div>
              )}

              {form.account_mode === "none" && (
                <p className="text-sm text-muted-foreground">
                  HR record only — no login will be created. You can link a user later.
                </p>
              )}

              {fieldErrors.employee && (
                <p className="text-sm text-destructive">{fieldErrors.employee}</p>
              )}
            </div>
          )}

          {step === 5 && (
            <dl className="grid gap-3 sm:grid-cols-2">
              <div>
                <dt className="text-sm text-muted-foreground">Name</dt>
                <dd className="font-medium">
                  {form.first_name} {form.last_name}
                </dd>
              </div>
              <div>
                <dt className="text-sm text-muted-foreground">Email / Phone</dt>
                <dd>
                  {form.email ?? "—"} / {form.phone ?? "—"}
                </dd>
              </div>
              <div>
                <dt className="text-sm text-muted-foreground">Join date</dt>
                <dd>{form.join_date ?? "—"}</dd>
              </div>
              <div>
                <dt className="text-sm text-muted-foreground">Employment type</dt>
                <dd className="capitalize">{form.employment_type}</dd>
              </div>
              <div>
                <dt className="text-sm text-muted-foreground">Active / Onboard</dt>
                <dd>
                  {form.is_active !== false ? "Active" : "Inactive"}
                  {" / "}
                  {form.onboard ? "Onboard" : "Skip onboard"}
                </dd>
              </div>
              <div>
                <dt className="text-sm text-muted-foreground">Account</dt>
                <dd>
                  {form.account_mode === "create_login"
                    ? `Create login · ${form.email ?? "—"} · ${form.roles?.[0] ?? "role?"}`
                    : form.account_mode === "link_existing"
                      ? `Link existing user #${form.user_id ?? "—"}`
                      : "No login"}
                </dd>
              </div>
              <div>
                <dt className="text-sm text-muted-foreground">Gross salary</dt>
                <dd>{form.gross_salary != null ? formatBdt(form.gross_salary) : "—"}</dd>
              </div>
              <div>
                <dt className="text-sm text-muted-foreground">Net salary</dt>
                <dd>{form.net_salary != null ? formatBdt(form.net_salary) : "—"}</dd>
              </div>
            </dl>
          )}
        </CardContent>
      </Card>

      <div className="flex justify-between">
        <Button
          variant="outline"
          disabled={step === 0}
          onClick={() => setStep((s) => s - 1)}
        >
          <ArrowLeft className="mr-2 h-4 w-4" />
          Previous
        </Button>
        {step < STEPS.length - 1 ? (
          <Button
            disabled={!canNext}
            onClick={() => setStep((s) => s + 1)}
            className="bg-emerald-600 hover:bg-emerald-500"
          >
            Next
            <ArrowRight className="ml-2 h-4 w-4" />
          </Button>
        ) : (
          <Button
            onClick={submit}
            disabled={createMutation.isPending}
            className="bg-emerald-600 hover:bg-emerald-500"
          >
            {createMutation.isPending ? "Saving…" : "Create employee"}
          </Button>
        )}
      </div>
    </div>
  );
}
