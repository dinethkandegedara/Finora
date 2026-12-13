import type { DecimalString } from '@/types/money';

export type CategoryDomainType = 'expense' | 'income' | 'asset' | 'liability';

export interface CategoryNode {
  id: number;
  ledger_account_id: number;
  parent_id: number | null;
  domain_type: CategoryDomainType;
  name: string;
  slug: string;
  icon_key: string;
  color_token: string;
  description: string | null;
  depth: number;
  sort_order: number;
  is_system: boolean;
  is_archived: boolean;
  archived_at: string | null;
  children?: CategoryNode[];
}

export interface CategorySummaryNode {
  id: number;
  name: string;
  slug: string;
  icon_key: string;
  color_token: string;
  depth: number;
  is_archived: boolean;
  direct_base_total: DecimalString;
  rolled_up_base_total: DecimalString;
  share_of_domain_percent: DecimalString | null;
  prior_period_total: DecimalString | null;
  delta_percent: DecimalString | null;
  children: CategorySummaryNode[];
}

export interface CategorySummaryResponse {
  domain_type: CategoryDomainType;
  base_currency_code: string;
  date_from: string;
  date_to: string;
  domain_total_base: DecimalString;
  prior_domain_total_base: DecimalString | null;
  categories: CategorySummaryNode[];
}

export interface CreateCategoryPayload {
  name: string;
  domain_type: CategoryDomainType;
  parent_id?: number | null;
  icon_key?: string;
  color_token?: string;
  description?: string | null;
  sort_order?: number;
}

export interface UpdateCategoryPayload {
  name?: string;
  parent_id?: number | null;
  icon_key?: string;
  color_token?: string;
  description?: string | null;
  sort_order?: number;
}

export type TagKind = 'tag' | 'label';

export interface TagItem {
  id: number;
  name: string;
  slug: string;
  tag_kind: TagKind;
  color_token: string;
  icon_key: string | null;
  is_archived: boolean;
  usage_count: number;
  created_at: string;
}

export interface RuleCondition {
  field: 'description' | 'payee' | 'amount' | 'financial_account_id' | 'transaction_type';
  operator:
    | 'contains'
    | 'not_contains'
    | 'starts_with'
    | 'ends_with'
    | 'equals'
    | 'gt'
    | 'gte'
    | 'lt'
    | 'lte'
    | 'between'
    | 'in';
  value: string | number | number[];
  value_max?: string | number | null;
}

export interface CategorizationRule {
  id: number;
  name: string;
  priority: number;
  match_logic: 'all' | 'any';
  conditions_json: RuleCondition[];
  assign_category_id: number | null;
  assign_category_name: string | null;
  assign_tag_ids: number[];
  stop_on_match: boolean;
  is_active: boolean;
  hit_count: number;
  last_matched_at: string | null;
}

export interface RuleDryRunResult {
  matched: boolean;
  matched_rule_ids: number[];
  matched_rule_names: string[];
  assign_category_id: number | null;
  assign_category_name: string | null;
  assign_tag_ids: number[];
}
