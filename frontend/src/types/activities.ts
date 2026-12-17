import type { DecimalString } from './money';

export type ActivityType =
  | 'gig_work'
  | 'ride_hailing'
  | 'food_delivery'
  | 'freelancing'
  | 'rental'
  | 'personal_project'
  | 'other';

export interface ActivitySummaryItem {
  id: number;
  income_activity_id: number;
  period_start_date: string;
  period_end_date: string;
  gross_revenue: DecimalString;
  operating_costs: DecimalString;
  distance_km: string | null;
  working_hours: string | null;
  trip_or_job_count: number | null;
  notes: string | null;
}

export interface IncomeActivityItem {
  id: number;
  name: string;
  activity_type: ActivityType;
  currency_code: string;
  status: 'active' | 'paused' | 'archived';
  notes: string | null;
  summaries?: ActivitySummaryItem[];
}

export interface ActivityUnitEconomicsPayload {
  activity_id: number;
  name: string;
  currency_code: string;
  summary_count: number;
  gross_revenue: DecimalString;
  operating_costs: DecimalString;
  net_profit: DecimalString;
  profit_margin_percent: string;
  total_distance_km: string;
  total_working_hours: string;
  total_trips: number;
  cost_per_km: DecimalString | null;
  revenue_per_km: DecimalString | null;
  cost_per_hour: DecimalString | null;
  net_profit_per_hour: DecimalString | null;
}

export interface VehicleComponentHealthItem {
  id: number;
  component_type: string;
  interval_km: string | null;
  last_serviced_km: string;
  last_serviced_date: string | null;
  used_km: string;
  remaining_km: string | null;
  wear_percent: number;
  estimated_replacement_cost: DecimalString;
  status: 'healthy' | 'due_soon' | 'overdue';
}

export interface VehicleReservePayload {
  vehicle_id: number;
  currency_code: string;
  maintenance_reserve_per_km: DecimalString;
  recommended_reserve_per_1000km: DecimalString;
  monthly_depreciation: DecimalString;
  component_breakdown: Array<{
    component_type: string;
    interval_km: string;
    estimated_replacement_cost: DecimalString;
    reserve_per_km: DecimalString;
  }>;
}

export interface VehicleItem {
  id: number;
  name: string;
  vehicle_type: string;
  registration_number: string | null;
  make_model: string | null;
  year: number | null;
  currency_code: string;
  current_odometer_km: string;
  fuel_type: string;
  service_records?: Array<{
    id: number;
    service_type: string;
    service_date: string;
    odometer_km: string | null;
    cost_amount: DecimalString;
    service_provider: string | null;
  }>;
}
