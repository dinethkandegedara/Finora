import type { DecimalString } from './money';

export type AssetType =
  | 'vehicle'
  | 'property'
  | 'gold_jewellery'
  | 'stock'
  | 'bond'
  | 'mutual_fund'
  | 'cryptocurrency'
  | 'business_ownership'
  | 'equipment'
  | 'other_valuable';

export type DepreciationMethod = 'none' | 'straight_line' | 'declining_balance';
export type PledgeStatus = 'free' | 'pledged';
export type AssetStatus = 'active' | 'disposed' | 'archived';
export type CostBasisMethod = 'fifo' | 'weighted_average';

export interface AssetValuationItem {
  id: number;
  valuation_date: string;
  valued_amount: DecimalString;
  valuation_method: string;
  notes: string | null;
}

export interface AssetItem {
  id: number;
  ledger_account_id: number;
  category_id: number | null;
  linked_financial_account_id: number | null;
  name: string;
  asset_type: AssetType;
  currency_code: string;
  acquisition_date: string;
  acquisition_cost: DecimalString;
  current_valuation: DecimalString;
  owned_valuation: DecimalString;
  unrealized_gain_loss: DecimalString;
  last_valued_at: string;
  ownership_percentage: DecimalString;
  depreciation_method: DepreciationMethod;
  useful_life_months: number | null;
  salvage_value: DecimalString;
  is_liquid: boolean;
  pledge_status: PledgeStatus;
  status: AssetStatus;
  disposed_at: string | null;
  metadata: Record<string, unknown> | null;
  notes: string | null;
  valuations?: AssetValuationItem[];
  linked_liabilities?: Array<{
    id: number;
    name: string;
    liability_type: string;
    principal_outstanding: DecimalString;
    status: string;
  }>;
}

export interface InvestmentLotItem {
  id: number;
  lot_date: string;
  quantity: DecimalString;
  remaining_quantity: DecimalString;
  unit_cost: DecimalString;
  fees_amount: DecimalString;
}

export interface InvestmentHoldingItem {
  id: number;
  asset_id: number;
  name: string;
  asset_type: AssetType;
  currency_code: string;
  ticker_symbol: string | null;
  exchange_name: string | null;
  cost_basis_method: CostBasisMethod;
  total_quantity: DecimalString;
  average_unit_cost: DecimalString;
  latest_unit_price: DecimalString;
  cost_basis: DecimalString;
  market_value: DecimalString;
  unrealized_gain_loss: DecimalString;
  unrealized_return_percent: string;
  lots: InvestmentLotItem[];
}

export interface NetWorthCurrentPayload {
  as_of_date: string;
  base_currency_code: string;
  liquid_accounts_base: DecimalString;
  investments_base: DecimalString;
  physical_assets_base: DecimalString;
  receivables_base: DecimalString;
  total_assets_base: DecimalString;
  total_liabilities_base: DecimalString;
  net_worth_base: DecimalString;
  liquid_net_worth_base: DecimalString;
  debt_to_asset_ratio_percent: string;
}

export interface NetWorthHistoryPoint {
  snapshot_date: string;
  base_currency_code: string;
  total_assets_base: DecimalString;
  total_liabilities_base: DecimalString;
  net_worth_base: DecimalString;
  liquid_net_worth_base: DecimalString;
}
