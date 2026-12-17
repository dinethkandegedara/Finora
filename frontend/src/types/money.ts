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

export const PRESET_THEME_IDS = [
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
] as const;

export type PresetThemeId = (typeof PRESET_THEME_IDS)[number];

export const THEME_IDS = [...PRESET_THEME_IDS, 'custom'] as const;

export type ThemeId = (typeof THEME_IDS)[number];

export type CustomBackgroundSource = 'pattern' | 'image';

export type PaletteSize = 1 | 2 | 3 | 4 | 5;

export type BackdropPattern =
  | 'gaussian-veil'
  | 'monochrome-silk'
  | 'radial-halo'
  | 'dual-nebula'
  | 'horizon-bloom'
  | 'split-aurora'
  | 'triadic-aurora'
  | 'prism-mesh'
  | 'layered-waves'
  | 'abstract-studio'
  | 'celestial-drift'
  | 'mosaic-glow'
  | 'chromatic-symphony'
  | 'constellation-canvas';

export type TextureArtId = '1' | '2' | '3' | '4' | '5' | '6';

export interface CustomThemeConfig {
  backgroundSource: CustomBackgroundSource;
  colorCount: PaletteSize;
  pattern: BackdropPattern;
  colors: string[];
  angle: number;
  blurPx: number;
  textureId: TextureArtId;
  hasCustomImage: boolean;
  customImageVersion: number;
}

export const DEFAULT_CUSTOM_THEME: CustomThemeConfig = {
  backgroundSource: 'pattern',
  colorCount: 3,
  pattern: 'triadic-aurora',
  colors: ['#1e1b4b', '#6d28d9', '#0f766e'],
  angle: 135,
  blurPx: 12,
  textureId: '1',
  hasCustomImage: false,
  customImageVersion: 0,
};

export function isPresetThemeId(value: string): value is PresetThemeId {
  return (PRESET_THEME_IDS as readonly string[]).includes(value);
}

export function isValidThemeId(value: string): value is ThemeId {
  return (THEME_IDS as readonly string[]).includes(value);
}
