export interface ReportMeta {
  date_from: string;
  date_to: string;
  preset: string;
  currency_code: string;
}

export interface CategoryReportRow {
  category_id: number | null;
  category_name: string;
  total: string;
  share_pct: string;
  count: number;
}

export interface IncomeStatementPayload {
  meta: ReportMeta;
  summary: {
    total_income: string;
    total_expenses: string;
    net_surplus: string;
    savings_rate_pct: string;
  };
  income_by_category: CategoryReportRow[];
  expenses_by_category: CategoryReportRow[];
}

export interface CashFlowStatementPayload {
  meta: ReportMeta;
  operating: { inflows: string; outflows: string; net: string };
  investing: { inflows: string; outflows: string; net: string };
  financing: { inflows: string; outflows: string; net: string };
  net_cash_change: string;
}

export interface NetWorthStatementPayload {
  meta: ReportMeta;
  current: {
    base_currency_code?: string;
    net_worth?: string;
    liquid_net_worth?: string;
    total_assets?: string;
    total_liabilities?: string;
  };
  history: {
    date: string;
    net_worth: string;
    liquid_net_worth: string;
    total_assets: string;
    total_liabilities: string;
  }[];
}

export interface FinancialRatiosPayload {
  meta: ReportMeta;
  health_score: number;
  health_band: 'strong' | 'stable' | 'watch' | 'critical';
  ratios: {
    savings_rate_pct: string;
    debt_to_asset_ratio_pct: string;
    liquid_runway_months: string;
    fixed_obligation_ratio_pct: string;
  };
}

export interface ComparativeTrendsPayload {
  meta: ReportMeta;
  monthly_series: { month: string; income: string; expenses: string; net: string }[];
  mom: {
    current_month: string;
    previous_month: string;
    income_delta: string;
    expense_delta: string;
  };
}

export interface SavedReportPresetItem {
  id: number;
  name: string;
  report_type: string;
  filters_json: Record<string, unknown> | null;
  is_pinned: boolean;
}

export interface ReportExportItem {
  id: number;
  report_type: string;
  format: 'csv' | 'pdf';
  status: string;
  file_size_bytes: number | null;
  completed_at: string | null;
  created_at: string;
}
