import type { ExperienceMode } from '@/types/money';

export interface UserProfileData {
  display_name: string | null;
  phone: string | null;
  country_code: string | null;
  avatar_path: string | null;
  bio: string | null;
}

export interface FinancialProfileData {
  base_currency_code: string;
  financial_year_start_month: number;
  financial_year_start_day: number;
  experience_mode: ExperienceMode;
  default_rounding_mode: string;
}

export interface UserSettingData {
  locale: string;
  timezone: string;
  date_format: string;
  theme_preference: string;
  privacy_blur_default: boolean;
  ai_insights_enabled: boolean;
}

export interface OnboardingProgressData {
  current_step: string;
  completed_steps: string[];
  is_completed: boolean;
  completed_at: string | null;
}

export interface AuthUser {
  public_id: string;
  name: string;
  email: string;
  email_verified_at: string | null;
  status: 'active' | 'deactivated';
  last_login_at: string | null;
  created_at: string | null;
  profile: UserProfileData | null;
  financial_profile: FinancialProfileData | null;
  settings: UserSettingData | null;
  onboarding_progress: OnboardingProgressData | null;
}

export interface CurrencyReference {
  code: string;
  name: string;
  symbol: string;
  decimal_digits: number;
  symbol_position: 'prefix' | 'suffix';
}

export interface CountryReference {
  code: string;
  name: string;
  default_currency_code: string | null;
  default_fy_start_month: number;
  default_fy_start_day: number;
  default_locale: string;
  default_timezone: string;
}

export interface TimezoneReference {
  identifier: string;
  region: string;
  utc_offset: string;
}

export interface UserSessionItem {
  id: number;
  session_type: 'web' | 'api_token';
  device_label: string;
  ip_address: string | null;
  last_active_at: string;
  created_at: string | null;
  is_current: boolean;
}

export interface AuditLogItem {
  id: number;
  user_id: number | null;
  event_type: string;
  auditable_type: string | null;
  auditable_id: number | null;
  request_id: string | null;
  ip_address: string | null;
  created_at: string;
}
