import type { DecimalString } from './money';

export type GoalType =
  | 'emergency_fund'
  | 'short_term_savings'
  | 'long_term_savings'
  | 'purchase'
  | 'education'
  | 'vehicle'
  | 'property'
  | 'retirement'
  | 'debt_free';

export type GoalStatus = 'active' | 'paused' | 'completed' | 'cancelled';

export interface GoalFundingAccountItem {
  id: number;
  financial_goal_id: number;
  financial_account_id: number;
  earmarked_amount: DecimalString;
  financial_account?: {
    id: number;
    name: string;
    currency_code: string;
    current_balance: DecimalString;
  };
}

export interface GoalMilestoneItem {
  id: number;
  financial_goal_id: number;
  title: string;
  target_amount: DecimalString;
  target_percent: string | null;
  is_reached: boolean;
  reached_at: string | null;
  is_system_default: boolean;
}

export interface GoalContributionItem {
  id: number;
  financial_goal_id: number;
  financial_account_id: number | null;
  linked_transaction_id: number | null;
  contribution_type: 'earmark' | 'release' | 'transfer_contribution' | 'interest_credit' | 'adjustment';
  amount: DecimalString;
  contribution_date: string;
  notes: string | null;
  financial_account?: {
    id: number;
    name: string;
  } | null;
}

export interface FinancialGoalItem {
  id: number;
  name: string;
  goal_type: GoalType;
  currency_code: string;
  target_amount: DecimalString;
  current_amount: DecimalString;
  target_date: string | null;
  priority: number;
  planned_monthly_contribution: DecimalString | null;
  linked_liability_id: number | null;
  emergency_months_target: number | null;
  icon_key: string;
  color_token: string;
  status: GoalStatus;
  completed_at: string | null;
  notes: string | null;
  funding_accounts?: GoalFundingAccountItem[];
  milestones?: GoalMilestoneItem[];
  contributions?: GoalContributionItem[];
  linked_liability?: {
    id: number;
    name: string;
    principal_outstanding: DecimalString;
  } | null;
}

export interface EmergencyFundReadinessPayload {
  base_currency_code: string;
  lookback_months: number;
  requires_manual_baseline: boolean;
  average_monthly_essential_expenses_base: DecimalString;
  emergency_fund_balance_base: DecimalString;
  months_covered: string | null;
  readiness_tier: 'critical' | 'building' | 'solid' | 'strong';
  target_3_months_base: DecimalString;
  target_6_months_base: DecimalString;
  target_12_months_base: DecimalString;
  gap_to_6_months_base: DecimalString;
}

export interface GoalProjectionPayload {
  goal_id: number;
  currency_code: string;
  target_amount: DecimalString;
  current_amount: DecimalString;
  remaining_amount: DecimalString;
  progress_percent: string;
  months_remaining: number | null;
  required_monthly_contribution: DecimalString | null;
  required_weekly_contribution: DecimalString | null;
  historical_monthly_pace: DecimalString;
  effective_monthly_pace: DecimalString;
  projected_months_to_complete: number | null;
  projected_completion_date: string | null;
  pace_status: 'completed' | 'ahead_of_schedule' | 'on_track' | 'behind_schedule' | 'stalled';
  monthly_shortfall: DecimalString;
}
