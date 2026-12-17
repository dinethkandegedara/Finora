import texture1 from '@/assets/bg-themes/1.png';
import texture2 from '@/assets/bg-themes/2.png';
import texture3 from '@/assets/bg-themes/3.png';
import texture4 from '@/assets/bg-themes/4.png';
import texture5 from '@/assets/bg-themes/5.png';
import texture6 from '@/assets/bg-themes/6.png';
import type {
  BackdropPattern,
  CustomThemeConfig,
  PaletteSize,
  PresetThemeId,
  TextureArtId,
} from '@/types/money';

export const TEXTURE_ART_URLS: Record<TextureArtId, string> = {
  '1': texture1,
  '2': texture2,
  '3': texture3,
  '4': texture4,
  '5': texture5,
  '6': texture6,
};

export interface GaussianPresetMeta {
  id: PresetThemeId;
  name: string;
  subtitle: string;
  mood: string;
  className: string;
}

export const GAUSSIAN_PRESETS: GaussianPresetMeta[] = [
  {
    id: 'theme1',
    name: 'Midnight Nebula',
    subtitle: 'Deep violet-indigo Gaussian veil',
    mood: 'Calm & Focused',
    className: 'bg-theme1',
  },
  {
    id: 'theme2',
    name: 'Obsidian Mist',
    subtitle: 'Smoked slate atmospheric grain',
    mood: 'Minimal Dark',
    className: 'bg-theme2',
  },
  {
    id: 'theme3',
    name: 'Deep Emerald Cloud',
    subtitle: 'Teal-forest soft Gaussian haze',
    mood: 'Fresh & Balanced',
    className: 'bg-theme3',
  },
  {
    id: 'theme4',
    name: 'Velvet Indigo',
    subtitle: 'Rich sapphire-indigo tonal texture',
    mood: 'Executive',
    className: 'bg-theme4',
  },
  {
    id: 'theme5',
    name: 'Cosmic Plum',
    subtitle: 'Muted amethyst & dusk plum bloom',
    mood: 'Warm Studio',
    className: 'bg-theme5',
  },
  {
    id: 'theme6',
    name: 'Oceanic Dusk',
    subtitle: 'Deep maritime blue-teal drift',
    mood: 'Serene',
    className: 'bg-theme6',
  },
  {
    id: 'theme7',
    name: 'Northern Aurora',
    subtitle: 'Arctic emerald & cyan Gaussian clouds',
    mood: 'Luminous',
    className: 'bg-theme7',
  },
  {
    id: 'theme8',
    name: 'Amber Horizon',
    subtitle: 'Warm bronze mist over dark obsidian',
    mood: 'Refined Warmth',
    className: 'bg-theme8',
  },
  {
    id: 'theme9',
    name: 'Nordic Pine',
    subtitle: 'Muted pine-jade & charcoal veil',
    mood: 'Grounded',
    className: 'bg-theme9',
  },
  {
    id: 'theme10',
    name: 'Rose Quartz Night',
    subtitle: 'Dusty crimson & deep violet glow',
    mood: 'Artistic',
    className: 'bg-theme10',
  },
  {
    id: 'theme11',
    name: 'Abyssal Sapphire',
    subtitle: 'Layered cobalt & cyan Gaussian mist',
    mood: 'Crisp Depth',
    className: 'bg-theme11',
  },
  {
    id: 'theme12',
    name: 'Graphite Silk',
    subtitle: 'Monochrome platinum-charcoal sheen',
    mood: 'Ultra Clean',
    className: 'bg-theme12',
  },
];

export const PALETTE_SIZES: PaletteSize[] = [1, 2, 3, 4, 5];

export interface PatternMeta {
  id: BackdropPattern;
  label: string;
  description: string;
  recommendedCounts: PaletteSize[];
  supportsAngle: boolean;
}

export const BACKDROP_PATTERNS: PatternMeta[] = [
  // 1-color monochromatic compositions
  {
    id: 'gaussian-veil',
    label: 'Gaussian Veil',
    description: 'Soft tonal Gaussian cloud layered over subtle atmospheric grain.',
    recommendedCounts: [1],
    supportsAngle: false,
  },
  {
    id: 'monochrome-silk',
    label: 'Monochrome Silk',
    description: 'Smooth satin light folds derived from a single primary tone.',
    recommendedCounts: [1],
    supportsAngle: true,
  },
  {
    id: 'radial-halo',
    label: 'Radial Halo',
    description: 'Centered ambient spotlight fading gracefully into deep shadow.',
    recommendedCounts: [1],
    supportsAngle: false,
  },
  // 2-color complementary dual-tone compositions
  {
    id: 'dual-nebula',
    label: 'Dual Nebula',
    description: 'Opposing soft Gaussian plumes with balanced dark-glass contrast.',
    recommendedCounts: [2],
    supportsAngle: false,
  },
  {
    id: 'horizon-bloom',
    label: 'Horizon Bloom',
    description: 'Atmospheric horizon wash pairing two harmonious tones.',
    recommendedCounts: [2],
    supportsAngle: true,
  },
  {
    id: 'split-aurora',
    label: 'Split Aurora',
    description: 'Diagonal dual-tone light curtain over a deep studio canvas.',
    recommendedCounts: [2],
    supportsAngle: true,
  },
  // 3-color triadic layered compositions
  {
    id: 'triadic-aurora',
    label: 'Triadic Aurora',
    description: 'Three floating Gaussian orbs arranged for calm depth.',
    recommendedCounts: [3],
    supportsAngle: false,
  },
  {
    id: 'prism-mesh',
    label: 'Prism Mesh',
    description: 'Soft diffused prism field with luminous triadic highlights.',
    recommendedCounts: [3],
    supportsAngle: true,
  },
  {
    id: 'layered-waves',
    label: 'Layered Waves',
    description: 'Overlapping curved tonal bands blended into dark silk.',
    recommendedCounts: [3],
    supportsAngle: true,
  },
  // 4-color abstract studio compositions
  {
    id: 'abstract-studio',
    label: 'Abstract Studio',
    description: 'Four-point balanced Gaussian art composition for rich glass UI.',
    recommendedCounts: [4],
    supportsAngle: false,
  },
  {
    id: 'celestial-drift',
    label: 'Celestial Drift',
    description: 'Sweeping multi-tone orbital clouds across a midnight field.',
    recommendedCounts: [4],
    supportsAngle: true,
  },
  {
    id: 'mosaic-glow',
    label: 'Mosaic Glow',
    description: 'Soft quadrant light wells with subtle architectural grid sheen.',
    recommendedCounts: [4],
    supportsAngle: false,
  },
  // 5-color sophisticated multi-node compositions
  {
    id: 'chromatic-symphony',
    label: 'Chromatic Symphony',
    description: 'Five-node gallery mesh calibrated for dark frosted glass.',
    recommendedCounts: [5],
    supportsAngle: false,
  },
  {
    id: 'constellation-canvas',
    label: 'Constellation Canvas',
    description: 'Luminous five-point celestial glow over subtle Gaussian texture.',
    recommendedCounts: [5],
    supportsAngle: true,
  },
];

export interface CuratedPalette {
  id: string;
  name: string;
  tagline: string;
  colors: string[];
  pattern: BackdropPattern;
}

export const CURATED_PALETTES_BY_SIZE: Record<PaletteSize, CuratedPalette[]> = {
  1: [
    {
      id: 'mono-indigo',
      name: 'Deep Indigo',
      tagline: 'Monochromatic executive slate',
      colors: ['#312e81'],
      pattern: 'gaussian-veil',
    },
    {
      id: 'mono-emerald',
      name: 'Emerald Vault',
      tagline: 'Quiet botanical dark glass',
      colors: ['#065f46'],
      pattern: 'monochrome-silk',
    },
    {
      id: 'mono-cobalt',
      name: 'Abyssal Cobalt',
      tagline: 'Focused maritime blue',
      colors: ['#1e40af'],
      pattern: 'radial-halo',
    },
    {
      id: 'mono-plum',
      name: 'Velvet Mulberry',
      tagline: 'Subtle studio violet',
      colors: ['#581c87'],
      pattern: 'gaussian-veil',
    },
  ],
  2: [
    {
      id: 'dual-sapphire-teal',
      name: 'Sapphire & Teal',
      tagline: 'Balanced oceanic dual-tone',
      colors: ['#1d4ed8', '#0d9488'],
      pattern: 'dual-nebula',
    },
    {
      id: 'dual-indigo-rose',
      name: 'Indigo & Crimson',
      tagline: 'Finora signature twilight',
      colors: ['#3730a3', '#be185d'],
      pattern: 'split-aurora',
    },
    {
      id: 'dual-slate-amber',
      name: 'Obsidian & Gold',
      tagline: 'Warm private-banking contrast',
      colors: ['#1e293b', '#b45309'],
      pattern: 'horizon-bloom',
    },
    {
      id: 'dual-emerald-cyan',
      name: 'Jade & Arctic',
      tagline: 'Crisp northern mist',
      colors: ['#047857', '#0284c7'],
      pattern: 'dual-nebula',
    },
  ],
  3: [
    {
      id: 'tri-finora',
      name: 'Finora Aurora',
      tagline: 'Deep indigo, violet & emerald',
      colors: ['#1e1b4b', '#6d28d9', '#0f766e'],
      pattern: 'triadic-aurora',
    },
    {
      id: 'tri-nordic',
      name: 'Nordic Fjord',
      tagline: 'Midnight blue, cyan & pine',
      colors: ['#0f172a', '#0284c7', '#059669'],
      pattern: 'prism-mesh',
    },
    {
      id: 'tri-dusk',
      name: 'Imperial Dusk',
      tagline: 'Plum, magenta & warm bronze',
      colors: ['#3b0764', '#9d174d', '#b45309'],
      pattern: 'layered-waves',
    },
    {
      id: 'tri-graphite',
      name: 'Titanium Frost',
      tagline: 'Steel, sapphire & muted teal',
      colors: ['#1e293b', '#1d4ed8', '#0f766e'],
      pattern: 'triadic-aurora',
    },
  ],
  4: [
    {
      id: 'quad-studio',
      name: 'Atelier Noir',
      tagline: 'Indigo, violet, rose & deep teal',
      colors: ['#1e1b4b', '#6d28d9', '#be185d', '#0f766e'],
      pattern: 'abstract-studio',
    },
    {
      id: 'quad-celestial',
      name: 'Celestial Drift',
      tagline: 'Cobalt, cyan, emerald & amethyst',
      colors: ['#172554', '#0369a1', '#047857', '#6d28d9'],
      pattern: 'celestial-drift',
    },
    {
      id: 'quad-amber-night',
      name: 'Gilded Horizon',
      tagline: 'Charcoal, bronze, plum & navy',
      colors: ['#0f172a', '#b45309', '#7e22ce', '#1e3a8a'],
      pattern: 'mosaic-glow',
    },
  ],
  5: [
    {
      id: 'penta-symphony',
      name: 'Chromatic Symphony',
      tagline: 'Midnight, violet, rose, cyan & emerald',
      colors: ['#1e1b4b', '#6d28d9', '#be185d', '#0284c7', '#059669'],
      pattern: 'chromatic-symphony',
    },
    {
      id: 'penta-constellation',
      name: 'Constellation',
      tagline: 'Obsidian, cobalt, teal, amber & plum',
      colors: ['#0f172a', '#1d4ed8', '#0d9488', '#b45309', '#7e22ce'],
      pattern: 'constellation-canvas',
    },
    {
      id: 'penta-aurora',
      name: 'Polar Spectrum',
      tagline: 'Deep navy, emerald, sky, indigo & orchid',
      colors: ['#082f49', '#047857', '#0284c7', '#4338ca', '#a21caf'],
      pattern: 'chromatic-symphony',
    },
  ],
};

export function getSuggestedPatternsForCount(count: PaletteSize): PatternMeta[] {
  return BACKDROP_PATTERNS.filter((p) => p.recommendedCounts.includes(count));
}

export function getSuggestedPalettesForCount(count: PaletteSize): CuratedPalette[] {
  return CURATED_PALETTES_BY_SIZE[count] ?? CURATED_PALETTES_BY_SIZE[3];
}

export function getDefaultPatternForCount(count: PaletteSize): BackdropPattern {
  return getSuggestedPatternsForCount(count)[0]?.id ?? 'triadic-aurora';
}

export function isValidBackdropPattern(value: string): value is BackdropPattern {
  return BACKDROP_PATTERNS.some((p) => p.id === value);
}

/**
 * Generates a fresh harmonious dark-glass-safe color palette for the chosen size.
 * Uses HSL hue harmony (monochromatic, complementary, triadic, tetradic, pentadic)
 * clamped to dark-glass luminance (22%–42%) so foreground typography stays crisp.
 */
function hslToHex(h: number, s: number, l: number): string {
  const hue = ((h % 360) + 360) % 360;
  const sat = Math.max(0, Math.min(100, s)) / 100;
  const light = Math.max(0, Math.min(100, l)) / 100;

  const c = (1 - Math.abs(2 * light - 1)) * sat;
  const x = c * (1 - Math.abs(((hue / 60) % 2) - 1));
  const m = light - c / 2;

  let r = 0;
  let g = 0;
  let b = 0;

  if (hue < 60) {
    r = c;
    g = x;
  } else if (hue < 120) {
    r = x;
    g = c;
  } else if (hue < 180) {
    g = c;
    b = x;
  } else if (hue < 240) {
    g = x;
    b = c;
  } else if (hue < 300) {
    r = x;
    b = c;
  } else {
    r = c;
    b = x;
  }

  const toHex = (v: number): string =>
    Math.round((v + m) * 255)
      .toString(16)
      .padStart(2, '0');

  return `#${toHex(r)}${toHex(g)}${toHex(b)}`;
}

export function generateHarmoniousPalette(count: PaletteSize, baseHue?: number): string[] {
  const startHue = typeof baseHue === 'number' ? baseHue : Math.floor(Math.random() * 360);
  const offsets: Record<PaletteSize, number[]> = {
    1: [0],
    2: [0, 155],
    3: [0, 115, 225],
    4: [0, 75, 165, 255],
    5: [0, 62, 134, 208, 284],
  };

  return offsets[count].map((offset, idx) => {
    const sat = 52 + ((idx * 11) % 24);
    const light = idx === 0 ? 24 : 30 + ((idx * 5) % 12);
    return hslToHex(startHue + offset, sat, light);
  });
}

function hexToRgba(hex: string, alpha: number): string {
  const clean = hex.replace('#', '');
  if (clean.length !== 6) {
    return `rgba(15, 23, 42, ${alpha})`;
  }
  const r = parseInt(clean.slice(0, 2), 16);
  const g = parseInt(clean.slice(2, 4), 16);
  const b = parseInt(clean.slice(4, 6), 16);
  return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

export interface ComputedBackdrop {
  backgroundColor: string;
  backgroundImage: string;
  backgroundSize: string;
  backgroundPosition: string;
}

export function buildCustomBackdrop(
  config: CustomThemeConfig,
  customImageUrl?: string | null,
): ComputedBackdrop {
  if (config.backgroundSource === 'image' && customImageUrl) {
    return {
      backgroundColor: '#0b1120',
      backgroundImage: `linear-gradient(180deg, rgba(6, 10, 22, 0.24), rgba(6, 10, 22, 0.42)), url("${customImageUrl}")`,
      backgroundSize: 'cover, cover',
      backgroundPosition: 'center, center',
    };
  }

  const palette = config.colors.slice(0, config.colorCount);
  const c0 = palette[0] ?? '#1e1b4b';
  const c1 = palette[1] ?? c0;
  const c2 = palette[2] ?? c1;
  const c3 = palette[3] ?? c2;
  const c4 = palette[4] ?? c3;
  const angle = config.angle ?? 135;
  const textureUrl = TEXTURE_ART_URLS[config.textureId] ?? texture1;

  switch (config.pattern) {
    case 'gaussian-veil':
      return {
        backgroundColor: '#080c16',
        backgroundImage: [
          `radial-gradient(72% 64% at 20% 18%, ${hexToRgba(c0, 0.78)} 0%, transparent 72%)`,
          `radial-gradient(66% 58% at 82% 82%, ${hexToRgba(c0, 0.48)} 0%, transparent 74%)`,
          `linear-gradient(160deg, ${hexToRgba(c0, 0.42)}, rgba(6, 10, 20, 0.92))`,
          `url("${textureUrl}")`,
        ].join(', '),
        backgroundSize: 'cover, cover, cover, cover',
        backgroundPosition: 'center',
      };

    case 'monochrome-silk':
      return {
        backgroundColor: '#070b14',
        backgroundImage: [
          `linear-gradient(${angle}deg, ${hexToRgba(c0, 0.82)} 0%, ${hexToRgba(c0, 0.28)} 48%, rgba(6, 10, 20, 0.94) 100%)`,
          `radial-gradient(58% 54% at 74% 26%, ${hexToRgba(c0, 0.56)} 0%, transparent 70%)`,
          `url("${textureUrl}")`,
        ].join(', '),
        backgroundSize: 'cover, cover, cover',
        backgroundPosition: 'center',
      };

    case 'radial-halo':
      return {
        backgroundColor: '#060a14',
        backgroundImage: [
          `radial-gradient(64% 60% at 50% 34%, ${hexToRgba(c0, 0.82)} 0%, ${hexToRgba(c0, 0.24)} 52%, rgba(6, 10, 20, 0.95) 100%)`,
          `url("${textureUrl}")`,
        ].join(', '),
        backgroundSize: 'cover, cover',
        backgroundPosition: 'center',
      };

    case 'dual-nebula':
      return {
        backgroundColor: '#070b16',
        backgroundImage: [
          `radial-gradient(64% 58% at 16% 22%, ${hexToRgba(c0, 0.84)} 0%, transparent 68%)`,
          `radial-gradient(62% 56% at 84% 78%, ${hexToRgba(c1, 0.76)} 0%, transparent 70%)`,
          `linear-gradient(155deg, ${hexToRgba(c0, 0.35)}, ${hexToRgba(c1, 0.28)})`,
        ].join(', '),
        backgroundSize: 'cover, cover, cover',
        backgroundPosition: 'center',
      };

    case 'horizon-bloom':
      return {
        backgroundColor: '#070b16',
        backgroundImage: [
          `radial-gradient(85% 48% at 50% 96%, ${hexToRgba(c1, 0.74)} 0%, transparent 72%)`,
          `radial-gradient(70% 54% at 22% 16%, ${hexToRgba(c0, 0.72)} 0%, transparent 74%)`,
          `linear-gradient(${angle}deg, ${hexToRgba(c0, 0.65)}, ${hexToRgba(c1, 0.45)})`,
        ].join(', '),
        backgroundSize: 'cover, cover, cover',
        backgroundPosition: 'center',
      };

    case 'split-aurora':
      return {
        backgroundColor: '#070b16',
        backgroundImage: [
          `linear-gradient(${angle}deg, ${hexToRgba(c0, 0.76)} 0%, rgba(7, 11, 22, 0.45) 50%, ${hexToRgba(c1, 0.72)} 100%)`,
          `radial-gradient(56% 56% at 82% 20%, ${hexToRgba(c1, 0.54)} 0%, transparent 68%)`,
          `radial-gradient(58% 58% at 18% 82%, ${hexToRgba(c0, 0.56)} 0%, transparent 68%)`,
        ].join(', '),
        backgroundSize: 'cover, cover, cover',
        backgroundPosition: 'center',
      };

    case 'triadic-aurora':
      return {
        backgroundColor: '#070b16',
        backgroundImage: [
          `radial-gradient(60% 56% at 14% 18%, ${hexToRgba(c0, 0.86)} 0%, transparent 66%)`,
          `radial-gradient(56% 54% at 86% 22%, ${hexToRgba(c1, 0.78)} 0%, transparent 64%)`,
          `radial-gradient(64% 56% at 56% 88%, ${hexToRgba(c2, 0.76)} 0%, transparent 68%)`,
          `linear-gradient(160deg, ${hexToRgba(c0, 0.45)}, rgba(7, 11, 22, 0.92))`,
        ].join(', '),
        backgroundSize: 'cover, cover, cover, cover',
        backgroundPosition: 'center',
      };

    case 'prism-mesh':
      return {
        backgroundColor: '#070b16',
        backgroundImage: [
          `conic-gradient(from ${angle}deg at 52% 46%, ${hexToRgba(c0, 0.52)}, ${hexToRgba(c1, 0.48)}, ${hexToRgba(c2, 0.52)}, ${hexToRgba(c0, 0.52)})`,
          `radial-gradient(72% 72% at 50% 50%, rgba(7, 11, 22, 0.25), rgba(7, 11, 22, 0.88))`,
        ].join(', '),
        backgroundSize: 'cover, cover',
        backgroundPosition: 'center',
      };

    case 'layered-waves':
      return {
        backgroundColor: '#070b16',
        backgroundImage: [
          `radial-gradient(95% 44% at 15% 10%, ${hexToRgba(c0, 0.76)} 0%, transparent 70%)`,
          `radial-gradient(95% 46% at 85% 52%, ${hexToRgba(c1, 0.68)} 0%, transparent 70%)`,
          `radial-gradient(95% 46% at 30% 95%, ${hexToRgba(c2, 0.72)} 0%, transparent 70%)`,
          `linear-gradient(${angle}deg, ${hexToRgba(c0, 0.42)}, ${hexToRgba(c2, 0.32)})`,
        ].join(', '),
        backgroundSize: 'cover, cover, cover, cover',
        backgroundPosition: 'center',
      };

    case 'abstract-studio':
      return {
        backgroundColor: '#070b16',
        backgroundImage: [
          `radial-gradient(54% 52% at 14% 16%, ${hexToRgba(c0, 0.84)} 0%, transparent 66%)`,
          `radial-gradient(52% 50% at 86% 18%, ${hexToRgba(c1, 0.78)} 0%, transparent 64%)`,
          `radial-gradient(54% 50% at 82% 84%, ${hexToRgba(c2, 0.76)} 0%, transparent 66%)`,
          `radial-gradient(56% 52% at 18% 86%, ${hexToRgba(c3, 0.74)} 0%, transparent 68%)`,
          `linear-gradient(160deg, ${hexToRgba(c0, 0.35)}, rgba(7, 11, 22, 0.92))`,
        ].join(', '),
        backgroundSize: 'cover',
        backgroundPosition: 'center',
      };

    case 'celestial-drift':
      return {
        backgroundColor: '#060a14',
        backgroundImage: [
          `radial-gradient(66% 42% at 24% 26%, ${hexToRgba(c1, 0.74)} 0%, transparent 68%)`,
          `radial-gradient(58% 48% at 78% 34%, ${hexToRgba(c2, 0.7)} 0%, transparent 66%)`,
          `radial-gradient(64% 52% at 54% 84%, ${hexToRgba(c3, 0.72)} 0%, transparent 70%)`,
          `linear-gradient(${angle}deg, ${hexToRgba(c0, 0.8)}, ${hexToRgba(c1, 0.32)}, ${hexToRgba(c3, 0.42)})`,
        ].join(', '),
        backgroundSize: 'cover',
        backgroundPosition: 'center',
      };

    case 'mosaic-glow':
      return {
        backgroundColor: '#070b16',
        backgroundImage: [
          'repeating-linear-gradient(0deg, rgba(255,255,255,0.035) 0px, rgba(255,255,255,0.035) 1px, transparent 1px, transparent 44px)',
          'repeating-linear-gradient(90deg, rgba(255,255,255,0.035) 0px, rgba(255,255,255,0.035) 1px, transparent 1px, transparent 44px)',
          `radial-gradient(56% 54% at 18% 20%, ${hexToRgba(c0, 0.8)} 0%, transparent 68%)`,
          `radial-gradient(52% 50% at 84% 22%, ${hexToRgba(c1, 0.74)} 0%, transparent 66%)`,
          `radial-gradient(54% 52% at 78% 82%, ${hexToRgba(c2, 0.72)} 0%, transparent 68%)`,
          `radial-gradient(54% 52% at 22% 84%, ${hexToRgba(c3, 0.7)} 0%, transparent 68%)`,
        ].join(', '),
        backgroundSize: '44px 44px, 44px 44px, cover, cover, cover, cover',
        backgroundPosition: 'center',
      };

    case 'chromatic-symphony':
      return {
        backgroundColor: '#060a14',
        backgroundImage: [
          `radial-gradient(50% 48% at 14% 16%, ${hexToRgba(c0, 0.82)} 0%, transparent 66%)`,
          `radial-gradient(48% 46% at 86% 18%, ${hexToRgba(c1, 0.76)} 0%, transparent 64%)`,
          `radial-gradient(46% 46% at 50% 48%, ${hexToRgba(c2, 0.56)} 0%, transparent 64%)`,
          `radial-gradient(52% 48% at 18% 86%, ${hexToRgba(c3, 0.74)} 0%, transparent 66%)`,
          `radial-gradient(52% 48% at 84% 84%, ${hexToRgba(c4, 0.74)} 0%, transparent 66%)`,
        ].join(', '),
        backgroundSize: 'cover',
        backgroundPosition: 'center',
      };

    case 'constellation-canvas':
      return {
        backgroundColor: '#060a14',
        backgroundImage: [
          `radial-gradient(48% 46% at 20% 24%, ${hexToRgba(c1, 0.72)} 0%, transparent 64%)`,
          `radial-gradient(46% 44% at 80% 22%, ${hexToRgba(c2, 0.68)} 0%, transparent 64%)`,
          `radial-gradient(50% 46% at 64% 78%, ${hexToRgba(c3, 0.68)} 0%, transparent 66%)`,
          `radial-gradient(46% 44% at 24% 82%, ${hexToRgba(c4, 0.66)} 0%, transparent 66%)`,
          `linear-gradient(${angle}deg, ${hexToRgba(c0, 0.74)}, rgba(6, 10, 20, 0.88))`,
          `url("${textureUrl}")`,
        ].join(', '),
        backgroundSize: 'cover',
        backgroundPosition: 'center',
      };
  }
}
