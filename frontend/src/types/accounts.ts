import type { DecimalString } from '@/types/money';

export type AccountType =
  | 'cash'
  | 'bank'
  | 'savings'
  | 'current'
  | 'fixed_deposit'
  | 'digital_wallet'
  | 'credit_card'
  | 'investment'
  | 'foreign_currency';

export interface AccountTypeOption {
  value: AccountType;
  label: string;
  group: 'cash_wallets' | 'bank_savings' | 'fixed_deposits' | 'credit_cards' | 'investments_fx';
  iconClass: string;
}

export const ACCOUNT_TYPE_OPTIONS: AccountTypeOption[] = [
  { value: 'cash', label: 'Physical Cash', group: 'cash_wallets', iconClass: 'zmdi zmdi-money' },
  { value: 'digital_wallet', label: 'Digital Wallet', group: 'cash_wallets', iconClass: 'zmdi zmdi-smartphone-android' },
  { value: 'bank', label: 'Bank Account', group: 'bank_savings', iconClass: 'zmdi zmdi-balance' },
  { value: 'savings', label: 'Savings Account', group: 'bank_savings', iconClass: 'zmdi zmdi-shield-check' },
  { value: 'current', label: 'Current / Checking', group: 'bank_savings', iconClass: 'zmdi zmdi-assignment-check' },
  { value: 'fixed_deposit', label: 'Fixed Deposit', group: 'fixed_deposits', iconClass: 'zmdi zmdi-lock-outline' },
  { value: 'credit_card', label: 'Credit Card', group: 'credit_cards', iconClass: 'zmdi zmdi-card' },
  { value: 'investment', label: 'Investment Account', group: 'investments_fx', iconClass: 'zmdi zmdi-trending-up' },
  { value: 'foreign_currency', label: 'Foreign Currency', group: 'investments_fx', iconClass: 'zmdi zmdi-globe' },
];

export const ACCOUNT_GROUP_LABELS: Record<AccountTypeOption['group'], string> = {
  cash_wallets: 'Cash & Digital Wallets',
  bank_savings: 'Bank & Savings Accounts',
  fixed_deposits: 'Fixed Deposits',
  credit_cards: 'Credit Cards',
  investments_fx: 'Investments & Foreign Currency',
};

export interface AccountMetrics {
  available_credit?: DecimalString;
  utilization_percent?: DecimalString;
  estimated_maturity_value?: DecimalString;
  days_to_maturity?: number;
  current_base_equivalent?: DecimalString;
  base_currency_code?: string;
  fx_rate_used?: DecimalString;
  fx_warning?: string;
}

export interface FinancialAccount {
  id: number;
  ledger_account_id: number;
  name: string;
  account_type: AccountType;
  ledger_account_type: 'asset' | 'liability';
  currency_code: string;
  institution_name: string | null;
  account_number_masked: string | null;
  opening_balance: DecimalString;
  opening_balance_date: string;
  current_balance: DecimalString;
  include_in_net_worth: boolean;
  include_in_budget_pool: boolean;
  is_liquid: boolean;
  is_archived: boolean;
  archived_at: string | null;
  has_ledger_entries: boolean;
  metadata: Record<string, unknown> | null;
  metrics: AccountMetrics;
  color_token: string | null;
  icon_key: string | null;
  sort_order: number;
  created_at: string;
  updated_at: string;
}

export interface AccountFxWarning {
  account_id: number;
  account_name: string;
  currency_code: string;
  message: string;
}

export interface AccountSummary {
  base_currency_code: string;
  total_liquid_cash_base: DecimalString;
  total_fixed_deposits_base: DecimalString;
  total_investment_cash_base: DecimalString;
  total_credit_card_debt_base: DecimalString;
  net_account_position_base: DecimalString;
  budgetable_liquid_pool_base: DecimalString;
  by_type: Record<string, DecimalString>;
  by_currency: Record<string, DecimalString>;
  fx_warnings: AccountFxWarning[];
}

export interface CreateAccountPayload {
  name: string;
  account_type: AccountType;
  currency_code: string;
  institution_name?: string | null;
  account_number_masked?: string | null;
  opening_balance?: DecimalString;
  opening_balance_date?: string;
  opening_fx_rate?: DecimalString | null;
  include_in_net_worth?: boolean;
  include_in_budget_pool?: boolean;
  is_liquid?: boolean;
  metadata?: Record<string, unknown> | null;
}

export interface UpdateAccountPayload {
  name?: string;
  account_type?: AccountType;
  currency_code?: string;
  institution_name?: string | null;
  account_number_masked?: string | null;
  include_in_net_worth?: boolean;
  include_in_budget_pool?: boolean;
  is_liquid?: boolean;
  metadata?: Record<string, unknown> | null;
}

export interface TransferPayload {
  from_account_id: number;
  to_account_id: number;
  source_amount: DecimalString;
  destination_amount?: DecimalString | null;
  fx_rate?: DecimalString | null;
  fee_amount?: DecimalString | null;
  entry_date: string;
  description?: string | null;
  memo?: string | null;
}

export interface AccountHistoryPoint {
  date: string;
  balance: DecimalString;
}

export interface AccountHistoryResponse {
  currency_code: string;
  range: string;
  from_date: string;
  to_date: string;
  points: AccountHistoryPoint[];
}

export interface AccountLedgerLine {
  journal_line_id: number;
  journal_entry_id: number;
  entry_number: string;
  entry_date: string;
  description: string;
  source_type: string;
  memo: string | null;
  debit_native_amount: DecimalString;
  credit_native_amount: DecimalString;
  signed_delta: DecimalString;
  running_balance: DecimalString;
  currency_code: string;
  is_reconciled: boolean;
}

export interface AccountReconciliation {
  id: number;
  financial_account_id: number;
  statement_date: string;
  statement_balance: DecimalString;
  starting_cleared_balance: DecimalString;
  cleared_balance: DecimalString;
  discrepancy: DecimalString;
  status: 'in_progress' | 'completed' | 'cancelled';
  adjustment_journal_entry_id: number | null;
  notes: string | null;
  completed_at: string | null;
  created_at: string;
}

export interface ReconciliationWorkbenchLine {
  journal_line_id: number;
  journal_entry_id: number;
  entry_number: string;
  entry_date: string;
  description: string;
  memo: string | null;
  debit_native_amount: DecimalString;
  credit_native_amount: DecimalString;
  signed_delta: DecimalString;
  is_cleared: boolean;
}

export interface ReconciliationWorkbenchPayload {
  reconciliation: AccountReconciliation;
  lines: ReconciliationWorkbenchLine[];
}
