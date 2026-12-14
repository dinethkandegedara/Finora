import type { DecimalString } from '@/types/money';

export type IncomeType =
  | 'salary'
  | 'freelance'
  | 'business'
  | 'gig_work'
  | 'commission'
  | 'rental'
  | 'investment'
  | 'gift'
  | 'other';

export type IncomeStabilityType = 'fixed' | 'variable' | 'mixed';

export type PayCadence =
  | 'weekly'
  | 'biweekly'
  | 'semi_monthly'
  | 'monthly'
  | 'quarterly'
  | 'annual'
  | 'irregular';

export type DeductionType =
  | 'tax'
  | 'pension_retirement'
  | 'insurance'
  | 'platform_commission'
  | 'union_fee'
  | 'loan_withholding'
  | 'other';

export type ExpectedIncomeStatus =
  | 'expected'
  | 'partially_received'
  | 'received'
  | 'overdue'
  | 'cancelled';

export interface DefaultDeductionTemplate {
  deduction_type: DeductionType;
  label: string;
  mode?: 'fixed' | 'percent';
  amount?: DecimalString | null;
  percent?: DecimalString | null;
  expense_category_id?: number | null;
  destination_account_id?: number | null;
}

export interface IncomeSourceItem {
  id: number;
  name: string;
  income_type: IncomeType;
  stability_type: IncomeStabilityType;
  pay_cadence: PayCadence;
  payer_name: string | null;
  default_currency_code: string;
  default_financial_account_id: number | null;
  default_financial_account: {
    id: number;
    name: string;
    currency_code: string;
  } | null;
  default_category_id: number | null;
  default_category: {
    id: number;
    name: string;
    icon_key: string;
    color_token: string;
  } | null;
  expected_gross_amount: DecimalString | null;
  expected_net_amount: DecimalString | null;
  expected_pay_day: number | null;
  default_deductions_json: DefaultDeductionTemplate[];
  is_active: boolean;
  notes: string | null;
  records_count: number | null;
  created_at: string;
  updated_at: string;
}

export interface IncomeDeductionItem {
  id: number;
  deduction_type: DeductionType;
  label: string;
  amount: DecimalString;
  base_amount: DecimalString;
  expense_category_id: number | null;
  destination_account_id: number | null;
}

export interface IncomeRecordItem {
  id: number;
  income_source_id: number;
  income_source: {
    id: number;
    name: string;
    income_type: IncomeType;
    stability_type: IncomeStabilityType;
    payer_name: string | null;
  } | null;
  transaction_id: number;
  transaction_status: 'posted' | 'voided' | null;
  journal_entry_id: number | null;
  financial_account: {
    id: number;
    name: string;
    currency_code: string;
  } | null;
  expected_income_id: number | null;
  received_date: string;
  pay_period_start: string | null;
  pay_period_end: string | null;
  currency_code: string;
  gross_amount: DecimalString;
  total_deductions_amount: DecimalString;
  net_amount: DecimalString;
  base_gross_amount: DecimalString;
  base_net_amount: DecimalString;
  reference_number: string | null;
  notes: string | null;
  deductions: IncomeDeductionItem[];
  created_at: string;
}

export interface ExpectedIncomeItem {
  id: number;
  income_source_id: number;
  income_source: {
    id: number;
    name: string;
    income_type: IncomeType;
    default_financial_account_id: number | null;
    default_category_id: number | null;
  } | null;
  title: string;
  expected_date: string;
  currency_code: string;
  expected_gross_amount: DecimalString;
  expected_net_amount: DecimalString;
  received_net_amount: DecimalString;
  variance_net_amount: DecimalString;
  progress_percent: number;
  probability_percent: number;
  status: ExpectedIncomeStatus;
  effective_status: ExpectedIncomeStatus;
  is_overdue: boolean;
  notes: string | null;
  matched_records_count: number | null;
  created_at: string;
}

export interface IncomeAnalyticsPayload {
  summary: {
    base_currency_code: string;
    date_from: string;
    date_to: string;
    total_gross_base: DecimalString;
    total_deductions_base: DecimalString;
    total_net_base: DecimalString;
    effective_deduction_rate_percent: DecimalString;
    fixed_income_base: DecimalString;
    variable_income_base: DecimalString;
    fixed_share_percent: DecimalString;
    record_count: number;
  };
  by_source: Array<{
    income_source_id: number;
    name: string;
    income_type: IncomeType;
    stability_type: IncomeStabilityType;
    gross_base: DecimalString;
    deductions_base: DecimalString;
    net_base: DecimalString;
    share_percent: DecimalString;
    record_count: number;
  }>;
  by_type: Array<{
    income_type: IncomeType;
    gross_base: DecimalString;
    deductions_base: DecimalString;
    net_base: DecimalString;
    share_percent: DecimalString;
    record_count: number;
  }>;
  by_deduction_type: Array<{
    deduction_type: DeductionType;
    amount_base: DecimalString;
    share_percent: DecimalString;
  }>;
  monthly_trend: Array<{
    month: string;
    gross_base: DecimalString;
    deductions_base: DecimalString;
    net_base: DecimalString;
  }>;
}

export interface IncomeForecastPayload {
  base_currency_code: string;
  months_ahead: number;
  confidence: 'high' | 'moderate' | 'low_history';
  history_months_analyzed: number;
  coefficient_of_variation: DecimalString;
  stability_score: 'high' | 'moderate' | 'volatile';
  fixed_vs_variable_ratio: {
    fixed_percent: DecimalString;
    variable_percent: DecimalString;
  };
  monthly_forecast: Array<{
    month: string;
    conservative_base: DecimalString;
    baseline_base: DecimalString;
    optimistic_base: DecimalString;
    fixed_share_base: DecimalString;
    variable_share_base: DecimalString;
  }>;
}
