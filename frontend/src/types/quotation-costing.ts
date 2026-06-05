export interface QuotationCostingLine {
  id?: number | null;
  quotation_line_id?: number | null;
  sort_order?: number;
  item_name: string;
  quantity: number;
  unit: string;
  unit_cost: number;
  total_cost: number;
  source?: "quotation_line" | "manual";
}

export interface QuotationCosting {
  id?: number | null;
  quotation_id: number;
  total_cost: number;
  quotation_value: number;
  profit: number;
  profit_margin_percent: number;
  lines: QuotationCostingLine[];
  created_by?: number | null;
  updated_by?: number | null;
  created_at?: string | null;
  updated_at?: string | null;
  is_draft?: boolean;
  creator?: { id: number; name: string } | null;
  updater?: { id: number; name: string } | null;
}

export interface QuotationCostingPayload {
  lines: Array<{
    item_name: string;
    quantity: number;
    unit: string;
    unit_cost: number;
    quotation_line_id?: number | null;
    source?: string;
  }>;
}
