import type { DecimalString } from './money';

export type ScheduleType =
  | 'recurring_income'
  | 'recurring_expense'
  | 'loan_installment'
  | 'interest_payment'
  | 'rent'
  | 'utility_bill'
  | 'subscription'
  | 'insurance'
  | 'tax'
  | 'licensing'
  | 'renewal'
  | 'maturity'
  | 'one_time_event';

export type ScheduleDirection = 'inflow' | 'outflow' | 'neutral_reminder';

export type RecurrenceFrequency =
  | 'once'
  | 'daily'
  | 'weekly'
  | 'biweekly'
  | 'monthly'
  | 'quarterly'
  | 'semi_annual'
  | 'annual'
  | 'custom_days'
  | 'custom_months';

export type WeekendShiftRule = 'none' | 'previous_business_day' | 'next_business_day';

export type CalendarEventSourceType =
  | 'schedule_occurrence'
  | 'subscription'
  | 'loan_installment'
  | 'gold_pawn_maturity'
  | 'fd_maturity'
  | 'credit_card_due'
  | 'expected_income';

export interface CalendarEventItem {
  event_key: string;
  source_type: CalendarEventSourceType;
  source_id: number;
  title: string;
  due_date: string;
  direction: ScheduleDirection;
  expected_amount: DecimalString;
  currency_code: string;
  base_expected_amount: DecimalString;
  status: string;
  action_url: string;
  actual_amount: DecimalString | null;
  actual_date: string | null;
}

export interface CalendarEventsPayload {
  date_from: string;
  date_to: string;
  base_currency_code: string;
  total_expected_inflows_base: DecimalString;
  total_expected_outflows_base: DecimalString;
  net_scheduled_flow_base: DecimalString;
  overdue_count: number;
  events: CalendarEventItem[];
}

export interface CalendarUpcomingPayload {
  days: number;
  overdue_count: number;
  upcoming_count: number;
  overdue: CalendarEventItem[];
  upcoming: CalendarEventItem[];
}

export interface BalanceOverlayDay {
  date: string;
  opening_base: DecimalString;
  scheduled_inflows_base: DecimalString;
  scheduled_outflows_base: DecimalString;
  projected_closing_base: DecimalString;
  is_negative_balance: boolean;
}

export interface BalanceOverlayPayload {
  date_from: string;
  date_to: string;
  base_currency_code: string;
  starting_liquid_balance_base: DecimalString;
  first_negative_date: string | null;
  days: BalanceOverlayDay[];
}

export interface RecurringScheduleVersionItem {
  id: number;
  version_number: number;
  effective_from_date: string;
  effective_to_date: string | null;
  expected_amount: DecimalString;
  currency_code: string;
  financial_account_id: number | null;
  category_id: number | null;
  recurrence_frequency: RecurrenceFrequency;
  interval_count: number;
  day_of_month: number | null;
  day_of_week: number | null;
  end_after_occurrences: number | null;
  end_date: string | null;
  weekend_shift_rule: WeekendShiftRule;
}

export interface RecurringScheduleItem {
  id: number;
  title: string;
  schedule_type: ScheduleType;
  direction: ScheduleDirection;
  auto_post_mode: 'manual_confirm' | 'auto_post_on_due';
  reminder_days_before: number;
  status: 'active' | 'paused' | 'ended' | 'cancelled';
  notes: string | null;
  latest_version?: RecurringScheduleVersionItem | null;
}
