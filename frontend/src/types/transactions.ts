import type { DecimalString } from '@/types/money';

export type TransactionType =
  | 'income'
  | 'expense'
  | 'transfer'
  | 'refund'
  | 'adjustment'
  | 'debt_receipt'
  | 'debt_repayment'
  | 'asset_purchase'
  | 'asset_disposal'
  | 'investment_buy'
  | 'investment_sell'
  | 'investment_income';

export type TransactionStatus = 'posted' | 'voided';

export interface TransactionTagSummary {
  id: number;
  name: string;
  tag_kind?: 'tag' | 'label';
  color_token: string;
}

export interface TransactionSplitItem {
  id: number;
  category_id: number;
  category: {
    id: number;
    name: string;
    icon_key: string;
    color_token: string;
  } | null;
  amount: DecimalString;
  base_amount: DecimalString;
  memo: string | null;
  sort_order: number;
  tags: TransactionTagSummary[];
}

export interface TransactionItem {
  id: number;
  journal_entry_id: number;
  financial_account_id: number;
  financial_account: {
    id: number;
    name: string;
    account_type: string;
    currency_code: string;
  } | null;
  counter_account_id: number | null;
  counter_account: {
    id: number;
    name: string;
    account_type: string;
    currency_code: string;
  } | null;
  category_id: number | null;
  category: {
    id: number;
    name: string;
    domain_type: string;
    icon_key: string;
    color_token: string;
  } | null;
  parent_transaction_id: number | null;
  transaction_type: TransactionType;
  status: TransactionStatus;
  transaction_date: string;
  currency_code: string;
  amount: DecimalString;
  base_currency_code: string;
  fx_rate_to_base: DecimalString;
  base_amount: DecimalString;
  payee: string | null;
  description: string;
  notes: string | null;
  reference_number: string | null;
  is_split: boolean;
  is_reconciled: boolean;
  import_batch_id: number | null;
  source_module: string | null;
  source_record_id: number | null;
  voided_at: string | null;
  void_reason: string | null;
  tags: TransactionTagSummary[];
  splits: TransactionSplitItem[];
  created_at: string;
  updated_at: string;
}

export interface TransactionSummaryMeta {
  base_currency_code: string;
  total_inflow_base: DecimalString;
  total_outflow_base: DecimalString;
  net_flow_base: DecimalString;
  matched_count: number;
}

export interface TransactionRevisionItem {
  id: number;
  revision_number: number;
  action: 'created' | 'updated' | 'voided';
  previous_journal_entry_id: number | null;
  new_journal_entry_id: number | null;
  snapshot_before: Record<string, unknown> | null;
  snapshot_after: Record<string, unknown>;
  change_reason: string | null;
  created_at: string;
}

export interface TransactionFilterState {
  date_from: string;
  date_to: string;
  account_id: string;
  category_id: number | null;
  tag_ids: number[];
  transaction_type: string;
  status: 'posted' | 'voided' | 'all';
  search: string;
  import_batch_id: string;
  sort_by: 'transaction_date' | 'amount' | 'created_at';
  sort_dir: 'asc' | 'desc';
  page: number;
  per_page: number;
}

export interface TransactionTemplateItem {
  id: number;
  name: string;
  transaction_type: TransactionType;
  financial_account_id: number | null;
  counter_account_id: number | null;
  category_id: number | null;
  default_amount: DecimalString | null;
  currency_code: string | null;
  payee: string | null;
  description: string | null;
  notes: string | null;
  default_splits_json: Array<{ category_id: number; amount: DecimalString; memo?: string | null }> | null;
  default_tag_ids: number[];
  usage_count: number;
  last_used_at: string | null;
}

export interface DuplicateCheckResult {
  has_exact_match: boolean;
  has_probable_match: boolean;
  matches: Array<{
    id: number;
    match_type: 'exact' | 'probable';
    transaction_date: string;
    amount: DecimalString;
    currency_code: string;
    description: string;
    payee: string | null;
  }>;
}

export interface ImportBatchItem {
  id: number;
  financial_account_id: number;
  financial_account_name: string | null;
  original_filename: string;
  status: 'uploaded' | 'mapped' | 'previewed' | 'processing' | 'completed' | 'failed' | 'rolled_back';
  total_rows: number;
  valid_rows: number;
  duplicate_rows: number;
  error_rows: number;
  imported_rows: number;
  created_at: string;
}

export interface ImportRowItem {
  id: number;
  row_number: number;
  raw_data: Record<string, string>;
  normalized: {
    transaction_date: string;
    transaction_type: TransactionType;
    amount: DecimalString;
    description: string;
    payee: string | null;
    reference_number: string | null;
    suggested_category_id: number | null;
    suggested_tag_ids: number[];
  } | null;
  status: 'valid' | 'duplicate' | 'error' | 'imported' | 'skipped';
  errors: string[];
  matched_transaction_id: number | null;
  created_transaction_id?: number | null;
}
