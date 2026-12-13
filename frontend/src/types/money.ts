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
  'custom',
] as const;

export type ThemeId = (typeof THEME_IDS)[number];

export type BackdropPattern =
  | 'solid'
  | 'linear'
  | 'radial'
  | 'aurora'
  | 'conic'
  | 'geometric'
  | 'texture-tint';

export type TextureArtId = '1' | '2' | '3' | '4' | '5' | '6';

export interface CustomThemeConfig {
  surfaceMode: 'dark' | 'light';
  pattern: BackdropPattern;
  colors: string[];
  angle: number;
  blurPx: number;
  textureId: TextureArtId;
}

export const DEFAULT_CUSTOM_THEME: CustomThemeConfig = {
  surfaceMode: 'dark',
  pattern: 'aurora',
  colors: ['#1e1b4b', '#6d28d9', '#be185d', '#0f766e'],
  angle: 135,
  blurPx: 12,
  textureId: '1',
};

export function isValidThemeId(value: string): value is ThemeId {
  return (THEME_IDS as readonly string[]).includes(value);
}
