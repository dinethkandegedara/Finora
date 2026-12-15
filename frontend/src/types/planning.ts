import type { DecimalString } from './money';

export interface CashFlowPeriodItem {
  period_label: string;
  date_from: string;
  date_to: string;
  opening_base: DecimalString;
  inflows_base: DecimalString;
  outflows_base: DecimalString;
  net_flow_base: DecimalString;
  closing_base: DecimalString;
  min_balance_base: DecimalString;
  is_negative: boolean;
}

export interface CashFlowProjectionPayload {
  granularity: 'daily' | 'weekly' | 'monthly';
  horizon_days: number;
  date_from: string;
  date_to: string;
  base_currency_code: string;
  starting_liquid_balance_base: DecimalString;
  ending_projected_balance_base: DecimalString;
  lowest_projected_balance_base: DecimalString;
  lowest_balance_date: string;
  first_negative_date: string | null;
  periods: CashFlowPeriodItem[];
}

export interface SafetyMarginPayload {
  rule: {
    min_liquid_balance_base: DecimalString;
    warning_buffer_days: number;
    max_debt_to_income_percent: string;
    min_emergency_months: number;
  };
  base_currency_code: string;
  lowest_projected_balance_base: DecimalString;
  lowest_balance_date: string;
  min_liquid_balance_base: DecimalString;
  is_breached: boolean;
  breach_amount_base: DecimalString;
  first_breach_date: string | null;
  safety_status: 'safe' | 'warning' | 'breached';
}

export interface DebtStrategyResult {
  strategy?: string;
  months_to_debt_free: number;
  debt_free_date: string;
  total_interest_paid: DecimalString;
  payoff_order: Array<{ liability_id: number; name: string; paid_off_month: number }>;
}

export interface DebtPayoffPayload {
  base_currency_code: string;
  extra_monthly_payment: DecimalString;
  active_debt_count: number;
  avalanche: DebtStrategyResult;
  snowball: DebtStrategyResult;
  interest_saved_by_avalanche: DecimalString;
  months_saved_by_avalanche: number;
}

export interface AffordabilityPayload {
  item_name: string;
  payment_mode: 'cash' | 'financed';
  purchase_price: DecimalString;
  base_currency_code: string;
  verdict: 'affordable' | 'tight_margin' | 'not_affordable';
  causes_negative_balance: boolean;
  breaches_safety_floor: boolean;
  safety_floor_base: DecimalString;
  baseline_lowest_balance_base: DecimalString;
  post_purchase_lowest_balance_base: DecimalString;
  recommendation: string;
}

export interface ScenarioAdjustmentItem {
  id?: number;
  title: string;
  direction: 'inflow' | 'outflow';
  amount: DecimalString;
  frequency: 'once' | 'monthly';
  effective_date: string;
}

export interface FinancialScenarioItem {
  id: number;
  name: string;
  description: string | null;
  horizon_days: number;
  adjustments: ScenarioAdjustmentItem[];
}

export interface ScenarioComparisonPayload {
  horizon_days: number;
  base_currency_code: string;
  baseline: {
    name: string;
    ending_projected_balance_base: DecimalString;
    lowest_projected_balance_base: DecimalString;
    first_negative_date: string | null;
  };
  scenarios: Array<{
    scenario_id: number;
    name: string;
    ending_projected_balance_base: DecimalString;
    lowest_projected_balance_base: DecimalString;
    first_negative_date: string | null;
    ending_delta_vs_baseline_base: DecimalString;
    lowest_delta_vs_baseline_base: DecimalString;
  }>;
}
