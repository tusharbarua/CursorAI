import type { Project } from "./projects";
import type { User } from "./api";

export interface InstallationCertificate {
  id: number;
  certificate_number: string;
  status: string;
  customer_name: string;
  customer_address: string;
  pv_module_size_wp: number;
  pv_module_count: number;
  module_model_number: string;
  inverter_model_number: string;
  installed_dc_capacity_wp: number;
  installed_dc_capacity_kwp: number;
  installed_dc_capacity_display: string;
  inverter_ac_capacity_kw: number;
  inverter_count: number;
  total_ac_capacity_kw: number;
  total_ac_capacity_display: string;
  installation_date: string;
  latitude?: number | null;
  longitude?: number | null;
  coordinates_dms?: string | null;
  verification_url: string;
  project_id?: number | null;
  project?: Project | null;
  created_by?: number | null;
  updated_by?: number | null;
  creator?: Pick<User, "id" | "name"> | null;
  updater?: Pick<User, "id" | "name"> | null;
  created_at?: string;
  updated_at?: string;
}

export interface InstallationCertificateStats {
  total_certificates: number;
  certificates_this_year: number;
  installed_capacity_certified_kwp: number;
  latest_certificates: InstallationCertificate[];
}

export interface PublicCertificateVerification {
  verified: boolean;
  title: string;
  certificate_number: string;
  customer_name: string;
  installation_date: string;
  installed_dc_capacity: string;
  total_ac_capacity: string;
  status: string;
  issued_by: string;
  coordinates_dms?: string | null;
  verification_url: string;
}

export type CreateInstallationCertificatePayload = {
  customer_name: string;
  customer_address: string;
  pv_module_size_wp: number;
  pv_module_count: number;
  module_model_number: string;
  inverter_model_number: string;
  inverter_ac_capacity_kw: number;
  inverter_count: number;
  installation_date: string;
  latitude?: number | null;
  longitude?: number | null;
  project_id?: number | null;
};
