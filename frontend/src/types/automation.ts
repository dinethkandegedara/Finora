export interface FinancialAlertItem {
  id: number;
  alert_type: string;
  severity: 'info' | 'warning' | 'critical';
  title: string;
  body: string;
  action_url: string | null;
  read_at: string | null;
  created_at: string;
}

export interface NotificationPreferenceItem {
  id: number;
  alert_type: string;
  in_app_enabled: boolean;
  email_enabled: boolean;
  quiet_hours_start: string | null;
  quiet_hours_end: string | null;
}

export interface AutomationRuleItem {
  id: number;
  name: string;
  priority: number;
  is_active: boolean;
  conditions_json: { field: string; op: string; value: string }[];
  actions_json: { type: string; category_id?: number; tag_id?: number }[];
  execution_count: number;
  last_executed_at: string | null;
}

export interface ScheduledReportSubscriptionItem {
  id: number;
  name: string;
  report_type: string;
  cadence: 'weekly' | 'monthly';
  format: 'csv' | 'pdf';
  is_active: boolean;
  next_run_at: string | null;
}
