import type { DecimalString } from './money';

export type LiabilityType =
  | 'personal_loan'
  | 'vehicle_lease'
  | 'gold_pawn'
  | 'credit_card'
  | 'borrowed_money'
  | 'mortgage'
  | 'business_personal_liability'
  | 'custom';

export type InterestConvention =
  | 'simple'
  | 'compound'
  | 'fixed_fee'
  | 'reducing_balance'
  | 'flat_rate'
  | 'daily_accrual'
  | 'monthly_accrual'
  | 'annual_accrual'
  | 'custom_tiered';

export type DayCountBasis = 'act_365' | 'act_360' | '30_360' | 'whole_months';
export type CompoundingFrequency = 'none' | 'daily' | 'monthly' | 'quarterly' | 'annual';
export type PaymentFrequency = 'weekly' | 'biweekly' | 'monthly' | 'quarterly' | 'maturity_bullet' | 'irregular';
export type PrepaymentMode = 'reduce_term' | 'recast_installment';
export type LiabilityStatus = 'active' | 'paid_off' | 'defaulted' | 'settled_early' | 'forfeited' | 'closed';
export type ScheduleStatus = 'upcoming' | 'due' | 'partial' | 'paid' | 'overdue' | 'waived';
export type PaymentType = 'regular' | 'partial' | 'advance_principal' | 'interest_only' | 'late_fee' | 'early_settlement';
export type PawnRedemptionStatus = 'active' | 'renewed' | 'redeemed' | 'forfeited';
export type ReceivableStatus = 'active' | 'partial' | 'repaid' | 'written_off';
export type ReceivableInterestConvention = 'none' | 'simple' | 'monthly_accrual';

export interface LiabilityScheduleItem {
  id: number;
  installment_number: number;
  due_date: string;
  opening_principal: DecimalString;
  scheduled_principal: DecimalString;
  scheduled_interest: DecimalString;
  scheduled_fees: DecimalString;
  scheduled_total: DecimalString;
  closing_principal: DecimalString;
  paid_amount: DecimalString;
  status: ScheduleStatus;
}

export interface LiabilityPaymentItem {
  id: number;
  transaction_id: number;
  liability_schedule_id: number | null;
  payment_date: string;
  payment_type: PaymentType;
  total_paid: DecimalString;
  principal_component: DecimalString;
  interest_component: DecimalString;
  fee_component: DecimalString;
  notes: string | null;
}

export interface LiabilityItem {
  id: number;
  ledger_account_id: number;
  name: string;
  liability_type: LiabilityType;
  lender_name: string | null;
  account_reference: string | null;
  currency_code: string;
  principal_original: DecimalString;
  principal_outstanding: DecimalString;
  accrued_interest_unpaid: DecimalString;
  unpaid_fees: DecimalString;
  interest_convention: InterestConvention;
  day_count_basis: DayCountBasis;
  compounding_frequency: CompoundingFrequency;
  interest_rate: DecimalString;
  rate_period: string;
  payment_frequency: PaymentFrequency;
  term_periods: number | null;
  start_date: string;
  first_payment_date: string | null;
  maturity_date: string | null;
  last_accrual_date: string;
  prepayment_mode: PrepaymentMode;
  custom_rule_config: Record<string, unknown> | null;
  status: LiabilityStatus;
  notes: string | null;
  schedules?: LiabilityScheduleItem[];
  payments?: LiabilityPaymentItem[];
}

export interface SchedulePreviewPayload {
  summary: {
    total_principal: DecimalString;
    total_interest: DecimalString;
    total_fees: DecimalString;
    total_payable: DecimalString;
    periodic_installment: DecimalString;
    monthly_irr_percent: string | null;
    nominal_apr_percent: string | null;
    effective_apr_percent: string | null;
  };
  installments: Array<{
    installment_number: number;
    due_date: string;
    opening_principal: DecimalString;
    scheduled_principal: DecimalString;
    scheduled_interest: DecimalString;
    scheduled_fees: DecimalString;
    scheduled_total: DecimalString;
    closing_principal: DecimalString;
  }>;
}

export interface SettlementQuotePayload {
  liability_id: number;
  currency_code: string;
  settlement_date: string;
  accrual_days: number;
  effective_days: number;
  principal_outstanding: DecimalString;
  accrued_interest_to_date: DecimalString;
  interest_rebate: DecimalString;
  net_interest_payable: DecimalString;
  unpaid_fees: DecimalString;
  early_termination_fee: DecimalString;
  net_settlement_amount: DecimalString;
  estimated_future_interest_saved: DecimalString;
}

export interface PawnItemRecord {
  id: number;
  item_description: string;
  quantity: number;
  karat_purity: DecimalString;
  gross_weight_grams: DecimalString;
  stone_deduction_grams: DecimalString;
  net_gold_weight_grams: DecimalString;
  assessed_value: DecimalString | null;
}

export interface PawnRenewalRecord {
  id: number;
  renewal_date: string;
  previous_ticket_number: string;
  new_ticket_number: string;
  previous_maturity_date: string;
  new_maturity_date: string;
  interest_paid: DecimalString;
  principal_reduced: DecimalString;
  renewal_fee_paid: DecimalString;
  new_principal_balance: DecimalString;
  receipt_reference: string | null;
}

export interface GoldPawnRedemptionQuote {
  pledge_id: number;
  currency_code: string;
  redemption_date: string;
  principal_outstanding: DecimalString;
  days_elapsed: number;
  billable_days: number;
  accrued_interest: DecimalString;
  unpaid_fees: DecimalString;
  ticket_fee: DecimalString;
  total_redemption_amount: DecimalString;
  days_until_maturity: number;
  is_overdue_maturity: boolean;
}

export interface GoldPawnPledgeItem {
  id: number;
  liability_id: number;
  lender_name: string;
  branch_name: string | null;
  ticket_number: string;
  pawn_date: string;
  renewal_due_date: string | null;
  maturity_date: string;
  total_gross_weight_grams: DecimalString;
  total_net_gold_weight_grams: DecimalString;
  assessed_gold_value: DecimalString | null;
  minimum_interest_days: number;
  redemption_status: PawnRedemptionStatus;
  redeemed_at: string | null;
  receipt_reference: string | null;
  notes: string | null;
  liability: {
    id: number;
    currency_code: string;
    principal_original: DecimalString;
    principal_outstanding: DecimalString;
    interest_rate: DecimalString;
    interest_convention: InterestConvention;
    last_accrual_date: string;
    status: LiabilityStatus;
  };
  items: PawnItemRecord[];
  renewals: PawnRenewalRecord[];
  live_quote: GoldPawnRedemptionQuote | null;
}

export interface GoldPawnVaultPayload {
  summary: {
    active_pledges_count: number;
    total_pledged_net_gold_grams: DecimalString;
    total_pawn_principal_base: DecimalString;
    total_accrued_interest_base: DecimalString;
    maturing_within_30_days_count: number;
  };
  pledges: GoldPawnPledgeItem[];
}

export interface DebtReceivableItem {
  id: number;
  counterparty_name: string;
  counterparty_contact: string | null;
  currency_code: string;
  principal_lent: DecimalString;
  principal_outstanding: DecimalString;
  interest_rate: DecimalString;
  interest_convention: ReceivableInterestConvention;
  lent_date: string;
  due_date: string | null;
  status: ReceivableStatus;
  notes: string | null;
}

export interface DebtReceivablesPayload {
  summary: {
    active_count: number;
    overdue_count: number;
    total_lent: DecimalString;
    total_outstanding: DecimalString;
  };
  receivables: DebtReceivableItem[];
}
