export interface AppNotificationData {
  reference?: string;
  created_by?: string;
  customer?: string;
  quotation_value?: string;
  date?: string;
  quotation_id?: number;
  href?: string;
  [key: string]: unknown;
}

export interface AppNotification {
  id: string;
  type: string;
  title: string | null;
  module: string | null;
  data: AppNotificationData;
  read_at: string | null;
  created_at: string;
}
