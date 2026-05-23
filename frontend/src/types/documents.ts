export type DrawingStatus = "draft" | "under_review" | "approved" | "superseded" | "archived";

export type ChecklistStatus = "missing" | "uploaded" | "submitted" | "approved" | "rejected" | "expired";

export interface SignedUrlResponse {
  url: string;
  expires_at: string;
  filename?: string;
  inline?: boolean;
}

export interface BundleGenerateResponse {
  job_token: string;
  status: "queued" | "completed";
  bundle_type: BundleType;
  token?: string;
  filename?: string;
  document_count?: number;
}

export interface BundleJobStatus {
  status: "queued" | "completed" | "failed";
  project_id?: number;
  bundle_type?: BundleType;
  token?: string;
  filename?: string;
  document_count?: number;
  error?: string;
  completed_at?: string;
}

export interface ProjectDocument {
  id: number;
  project_id: number;
  folder_id?: number | null;
  name: string;
  original_filename: string;
  category?: string | null;
  category_label?: string | null;
  mime_type?: string | null;
  size_bytes: number;
  current_version: number;
  drawing_status?: DrawingStatus | null;
  revision_label?: string | null;
  is_archived: boolean;
  download_count: number;
  tags?: string[];
  created_at?: string;
}

export interface DocumentFolder {
  id: number;
  name: string;
  slug: string;
  category?: string | null;
  parent_id?: number | null;
  children?: DocumentFolder[];
}

export interface DocumentVersion {
  id: number;
  version_number: number;
  change_notes?: string | null;
  size_bytes: number;
  is_current?: boolean;
  uploader?: { name: string } | null;
  created_at?: string;
}

export interface DocumentComment {
  id: number;
  body: string;
  user?: { name: string } | null;
  created_at: string;
}

export interface ProjectDocumentChecklist {
  id: number;
  item_code: string;
  item_label: string;
  is_required: boolean;
  status: ChecklistStatus;
  document_id?: number | null;
  expiry_date?: string | null;
  notes?: string | null;
}

export interface MediaAlbum {
  id: number;
  title: string;
  album_type: string;
  description?: string | null;
  captured_date?: string | null;
  items?: MediaAlbumItem[];
}

export interface MediaAlbumItem {
  id: number;
  document_id: number;
  caption?: string | null;
  comparison_role?: string;
  document?: ProjectDocument;
}

export type BundleType = "handover" | "net_metering" | "engineering" | "warranty" | "client_delivery";

export const DOCUMENT_CATEGORIES: { value: string; label: string }[] = [
  { value: "quotation", label: "Quotation" },
  { value: "proposal", label: "Proposal" },
  { value: "agreement", label: "Agreement" },
  { value: "boq", label: "BOQ" },
  { value: "sld", label: "SLD" },
  { value: "electrical_drawings", label: "Electrical drawings" },
  { value: "structural_drawings", label: "Structural drawings" },
  { value: "load_calculation", label: "Load calculation" },
  { value: "datasheets", label: "Datasheets" },
  { value: "utility_bill", label: "Utility bill" },
  { value: "nid_trade_license", label: "NID / Trade license" },
  { value: "net_metering", label: "Net metering" },
  { value: "completion_report", label: "Completion report" },
  { value: "commissioning_report", label: "Commissioning report" },
  { value: "warranty", label: "Warranty" },
  { value: "site_photos", label: "Site photos" },
  { value: "drone_inspection", label: "Drone inspection" },
  { value: "thermal_inspection", label: "Thermal inspection" },
  { value: "safety_checklist", label: "Safety checklist" },
  { value: "material_delivery", label: "Material delivery" },
  { value: "invoice_copy", label: "Invoice copy" },
  { value: "payment_receipt", label: "Payment receipt" },
];

export const BUNDLE_TYPES: { value: BundleType; label: string }[] = [
  { value: "handover", label: "Complete handover package" },
  { value: "net_metering", label: "Net metering submission" },
  { value: "engineering", label: "Engineering drawings" },
  { value: "warranty", label: "Warranty package" },
  { value: "client_delivery", label: "Client delivery package" },
];
