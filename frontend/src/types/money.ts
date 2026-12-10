/**
 * Canonical string representation for all monetary amounts, FX rates,
 * asset quantities, and interest rates. Never use JS `number` for
 * authoritative financial values (ADR-012).
 */
export type DecimalString = string;

export interface MonetaryValue {
  amount: DecimalString;
  currency_code: string;
  minor_unit_scale: number;
}

export type ExperienceMode = 'essential' | 'balanced' | 'advanced';

export type ThemeId =
  | 'bg-theme1'
  | 'bg-theme2'
  | 'bg-theme3'
  | 'bg-theme4'
  | 'bg-theme5'
  | 'bg-theme6'
  | 'bg-theme7'
  | 'bg-theme8'
  | 'bg-theme9'
  | 'bg-theme10'
  | 'bg-theme11'
  | 'bg-theme12'
  | 'bg-theme13'
  | 'bg-theme14'
  | 'bg-theme15'
  | 'bg-theme-light';
