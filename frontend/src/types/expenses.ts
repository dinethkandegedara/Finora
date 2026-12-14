import type { DecimalString } from '@/types/money';

export type SubscriptionBillingCycle =
  | 'weekly'
  | 'biweekly'
  | 'monthly'
  | 'quarterly'
  | 'semi_annual'
  | 'annual';

export type SubscriptionStatus = 'active' | 'paused' | 'cancelled';

export type SharedSplitStatus = 'pending' | 'partial' | 'settled' | 'forgiven';

export type SpendingLimitScope = 'category' | 'merchant' | 'total_discretionary';
export type SpendingLimitPeriod = 'daily' | 'weekly' | 'monthly';

export interface ExpenseAnalyticsPayload {
  summary: {
    base_currency_code: string;
    date_from: string;
    date_to: string;
    total_net_expense_base: DecimalString;
    daily_burn_rate_base: DecimalString;
    projected_eom_base: DecimalString;
    fixed_share_percent: DecimalString;
    essential_share_percent: DecimalString;
    essential_base: DecimalString;
    non_essential_base: DecimalString;
  };
  by_nature: Array<{
    nature: 'fixed' | 'variable' | 'discretionary';
    amount_base: DecimalString;
  }>;
  top_categories: Array<{
    category_id: number;
    name: string;
    icon_key: string;
    color_token: string;
    amount_base: DecimalString;
    share_percent: DecimalString;
  }>;
  day_of_week: Array<{
    day: string;
    amount_base: DecimalString;
  }>;
}

export interface SubscriptionItem {
  id: number;
  name: string;
  merchant_id: number | null;
  merchant: { id: number; name: string } | null;
  category_id: number;
  category: { id: number; name: string; icon_key: string; color_token: string } | null;
  financial_account_id: number | null;
  financial_account: { id: number; name: string; currency_code: string } | null;
  billing_cycle: SubscriptionBillingCycle;
  amount: DecimalString;
  previous_amount: DecimalString | null;
  price_hiked: boolean;
  monthly_equivalent: DecimalString;
  annual_equivalent: DecimalString;
  currency_code: string;
  start_date: string;
  next_billing_date: string;
  trial_ends_at: string | null;
  cancel_reminder_days: number;
  status: SubscriptionStatus;
  auto_renew: boolean;
  notes: string | null;
}

export interface SubscriptionSummary {
  base_currency_code: string;
  active_count: number;
  monthly_equivalent_base: DecimalString;
  annual_equivalent_base: DecimalString;
  due_next_30_days_count: number;
  price_hike_count: number;
}

export interface SharedExpenseSplitItem {
  id: number;
  transaction_id: number;
  transaction_date: string | null;
  description: string | null;
  currency_code: string | null;
  category_name: string | null;
  participant_name: string;
  participant_contact: string | null;
  share_amount: DecimalString;
  reimbursed_amount: DecimalString;
  remaining_amount: DecimalString;
  base_share_amount: DecimalString;
  status: SharedSplitStatus;
  due_date: string | null;
  notes: string | null;
}

export interface ReceivablesSummary {
  base_currency_code: string;
  total_outstanding_base: DecimalString;
  open_splits_count: number;
  by_contact: Array<{
    participant_name: string;
    participant_contact: string | null;
    outstanding_amount: DecimalString;
    currency_code: string;
    open_splits_count: number;
  }>;
}

export interface SpendingLimitItem {
  id: number;
  name: string;
  scope_type: SpendingLimitScope;
  category_id: number | null;
  category_name: string | null;
  merchant_id: number | null;
  merchant_name: string | null;
  period_type: SpendingLimitPeriod;
  period_start: string;
  period_end: string;
  currency_code: string;
  limit_amount: DecimalString;
  spent_amount: DecimalString;
  remaining_amount: DecimalString;
  utilization_percent: DecimalString;
  warning_threshold_percent: number;
  status: 'ok' | 'warning' | 'exceeded';
  is_active: boolean;
}

export interface MerchantItem {
  id: number;
  name: string;
  normalized_name: string;
  default_category_id: number | null;
  default_category_name: string | null;
  website_url: string | null;
  notes: string | null;
  transaction_count: number;
  total_spend_base: DecimalString;
}

export interface TopMerchantItem {
  merchant_id: number;
  name: string;
  transaction_count: number;
  total_spend_base: DecimalString;
}
