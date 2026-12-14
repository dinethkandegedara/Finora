import type { DecimalString } from './money';

export type BudgetMethodology = 'category' | 'zero_based' | 'envelope' | 'percentage' | 'flexible';
export type BudgetCadence = 'monthly' | 'weekly' | 'custom_cycle';
export type RolloverMode = 'reset' | 'carry_positive' | 'carry_both' | 'sweep_to_savings';
export type AllocationGroup = 'needs' | 'wants' | 'savings' | 'debt' | 'emergency' | 'flexible';
export type BudgetPeriodStatus = 'active' | 'closed' | 'upcoming';
export type BudgetAlertLevel = 'exceeded' | 'warning' | 'pace_warning';

export interface BudgetItem {
  id: number;
  name: string;
  methodology: BudgetMethodology;
  cadence: BudgetCadence;
  cycle_start_day: number;
  currency_code: string;
  default_rollover_mode: RolloverMode;
  percentage_rules: Record<string, DecimalString> | null;
  is_active: boolean;
  is_default: boolean;
  created_at: string | null;
  updated_at: string | null;
}

export interface BudgetAllocationItem {
  id: number;
  budget_period_id: number;
  category_id: number | null;
  category_name?: string | null;
  allocation_group: AllocationGroup;
  label: string | null;
  planned_amount: DecimalString;
  rollover_in_amount: DecimalString;
  rollover_mode_override: RolloverMode | null;
  alert_threshold_percent: number;
}

export interface BudgetPeriodItem {
  id: number;
  budget_id: number;
  period_label: string;
  start_date: string;
  end_date: string;
  status: BudgetPeriodStatus;
  expected_income_amount: DecimalString | null;
  closed_at: string | null;
  allocations: BudgetAllocationItem[];
}

export interface BudgetVarianceAllocationRow {
  allocation_id: number;
  category_id: number | null;
  category_name: string;
  icon_key: string;
  color_token: string;
  allocation_group: AllocationGroup;
  label: string | null;
  planned_amount: DecimalString;
  rollover_in_amount: DecimalString;
  effective_budget: DecimalString;
  actual_spent: DecimalString;
  remaining: DecimalString;
  utilization_percent: DecimalString;
  daily_safe_to_spend: DecimalString;
  alert_threshold_percent: number;
  rollover_mode: RolloverMode;
  status: 'ok' | 'warning' | 'exceeded';
}

export interface UnbudgetedSpendingRow {
  category_id: number;
  category_name: string;
  icon_key: string;
  color_token: string;
  actual_spent: DecimalString;
}

export interface BudgetVariancePayload {
  period_id: number;
  budget_id: number;
  period_label: string;
  start_date: string;
  end_date: string;
  status: BudgetPeriodStatus;
  currency_code: string;
  total_days: number;
  days_elapsed: number;
  days_remaining: number;
  summary: {
    expected_income_amount: DecimalString | null;
    total_planned: DecimalString;
    total_rollover_in: DecimalString;
    total_effective_budget: DecimalString;
    total_actual_spent: DecimalString;
    total_remaining: DecimalString;
    daily_safe_to_spend: DecimalString;
    unbudgeted_spent_total: DecimalString;
  };
  allocations: BudgetVarianceAllocationRow[];
  unbudgeted_spending: UnbudgetedSpendingRow[];
}

export interface BudgetStrategySummary {
  period_id: number;
  methodology: BudgetMethodology;
  expected_income: DecimalString;
  total_planned: DecimalString;
  unassigned_amount: DecimalString;
  zbb_status: 'balanced' | 'under_allocated' | 'over_allocated';
  percentage_rules: Record<string, DecimalString> | null;
  group_breakdown: Record<
    string,
    {
      planned_amount: DecimalString;
      percent_of_income: DecimalString;
    }
  >;
}

export interface BudgetEnvelopeItem {
  id: number;
  budget_id: number;
  category_id: number | null;
  category_name?: string | null;
  name: string;
  currency_code: string;
  current_balance: DecimalString;
  target_amount: DecimalString | null;
  is_archived: boolean;
}

export interface UnallocatedFundsPayload {
  currency_code: string;
  budgetable_liquid_cash: DecimalString;
  total_envelopes_funded: DecimalString;
  total_earmarked_goals: DecimalString;
  unallocated_funds: DecimalString;
  is_over_allocated: boolean;
}

export interface BudgetAlertItem {
  allocation_id: number;
  category_id: number | null;
  category_name: string;
  alert_level: BudgetAlertLevel;
  severity: 'danger' | 'warning';
  utilization_percent: DecimalString;
  alert_threshold_percent: number;
  actual_spent: DecimalString;
  effective_budget: DecimalString;
  overrun_amount: DecimalString;
  projected_end_spend: DecimalString | null;
  message: string;
}

export interface BudgetAlertsPayload {
  period_id: number;
  budget_id: number;
  period_label: string;
  currency_code: string;
  days_elapsed: number;
  total_days: number;
  pace_evaluation_active: boolean;
  alert_counts: {
    total: number;
    exceeded: number;
    warning: number;
    pace_warning: number;
  };
  alerts: BudgetAlertItem[];
  savings_fulfillment: {
    planned_total: DecimalString;
    allocations_count: number;
    items: Array<{
      allocation_id: number;
      allocation_group: AllocationGroup;
      label: string;
      planned_amount: DecimalString;
      effective_budget: DecimalString;
    }>;
  };
}

export interface PeriodClosePreviewRow {
  allocation_id: number;
  category_id: number | null;
  category_name: string;
  allocation_group: AllocationGroup;
  effective_budget: DecimalString;
  actual_spent: DecimalString;
  closing_variance: DecimalString;
  rollover_mode: RolloverMode;
  next_rollover_in: DecimalString;
  sweep_to_savings_amount: DecimalString;
}

export interface PeriodClosePreviewPayload {
  period_id: number;
  period_label: string;
  status: BudgetPeriodStatus;
  currency_code: string;
  next_period_start: string;
  next_period_end: string;
  total_sweep_to_savings: DecimalString;
  total_next_rollover_in: DecimalString;
  rows: PeriodClosePreviewRow[];
}
