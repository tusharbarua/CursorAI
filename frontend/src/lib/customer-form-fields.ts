import type { FormFieldDef } from "@/components/shared/entity-form-dialog";

export const CUSTOMER_FORM_FIELDS: FormFieldDef[] = [
  { name: "name", label: "Company / Name", type: "text", required: true, colSpan: 2 },
  { name: "contact_person", label: "Contact person", type: "text" },
  {
    name: "customer_type",
    label: "Type",
    type: "select",
    options: [
      { value: "residential", label: "Residential" },
      { value: "commercial", label: "Commercial" },
      { value: "industrial", label: "Industrial" },
      { value: "government", label: "Government" },
    ],
  },
  { name: "email", label: "Email", type: "email" },
  { name: "phone", label: "Phone", type: "text" },
  { name: "alternate_phone", label: "Alternate phone", type: "text" },
  { name: "district", label: "District", type: "text" },
  { name: "site_address", label: "Site address", type: "textarea", colSpan: 2 },
  { name: "billing_address", label: "Billing address", type: "textarea", colSpan: 2 },
  { name: "credit_limit", label: "Credit limit", type: "number", step: "0.01" },
  {
    name: "status",
    label: "Status",
    type: "select",
    options: [
      { value: "active", label: "Active" },
      { value: "prospect", label: "Prospect" },
      { value: "inactive", label: "Inactive" },
      { value: "blocked", label: "Blocked" },
    ],
  },
  { name: "notes", label: "Notes", type: "textarea", colSpan: 2 },
];
