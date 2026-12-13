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

export const THEME_IDS = [
  'theme1',
  'theme2',
  'theme3',
  'theme4',
  'theme5',
  'theme6',
  'theme7',
  'theme8',
  'theme9',
  'theme10',
  'theme11',
  'theme12',
  'theme13',
  'theme14',
  'theme15',
  'theme-light',
] as const;

export type ThemeId = (typeof THEME_IDS)[number];

export function isValidThemeId(value: string): value is ThemeId {
  return (THEME_IDS as readonly string[]).includes(value);
}
