import texture1 from '@/assets/bg-themes/1.png';
import texture2 from '@/assets/bg-themes/2.png';
import texture3 from '@/assets/bg-themes/3.png';
import texture4 from '@/assets/bg-themes/4.png';
import texture5 from '@/assets/bg-themes/5.png';
import texture6 from '@/assets/bg-themes/6.png';
import type { BackdropPattern, CustomThemeConfig, TextureArtId } from '@/types/money';

export const TEXTURE_ART_URLS: Record<TextureArtId, string> = {
  '1': texture1,
  '2': texture2,
  '3': texture3,
  '4': texture4,
  '5': texture5,
  '6': texture6,
};

export interface PatternMeta {
  id: BackdropPattern;
  label: string;
  minColors: number;
  maxColors: number;
  supportsAngle: boolean;
  supportsTexture: boolean;
}

export const BACKDROP_PATTERNS: PatternMeta[] = [
  { id: 'solid', label: 'Solid Color', minColors: 1, maxColors: 1, supportsAngle: false, supportsTexture: false },
  { id: 'linear', label: 'Linear Gradient', minColors: 2, maxColors: 4, supportsAngle: true, supportsTexture: false },
  { id: 'radial', label: 'Radial Glow', minColors: 2, maxColors: 3, supportsAngle: false, supportsTexture: false },
  { id: 'aurora', label: 'Aurora Mesh', minColors: 3, maxColors: 4, supportsAngle: false, supportsTexture: false },
  { id: 'conic', label: 'Conic Prism', minColors: 2, maxColors: 4, supportsAngle: true, supportsTexture: false },
  { id: 'geometric', label: 'Geometric Grid', minColors: 2, maxColors: 3, supportsAngle: true, supportsTexture: false },
  { id: 'texture-tint', label: 'Gaussian Art + Tint', minColors: 2, maxColors: 3, supportsAngle: true, supportsTexture: true },
];

export interface QuickPalette {
  name: string;
  colors: string[];
  pattern: BackdropPattern;
  surfaceMode: 'dark' | 'light';
}

export const QUICK_PALETTES: QuickPalette[] = [
  { name: 'Finora Brand', colors: ['#1e1b4b', '#6d28d9', '#be185d', '#0f766e'], pattern: 'aurora', surfaceMode: 'dark' },
  { name: 'Emerald Vault', colors: ['#022c22', '#065f46', '#0d9488'], pattern: 'linear', surfaceMode: 'dark' },
  { name: 'Midnight Gold', colors: ['#0f172a', '#1e293b', '#b45309'], pattern: 'radial', surfaceMode: 'dark' },
  { name: 'Cyber Prism', colors: ['#1d4ed8', '#7c3aed', '#db2777', '#06b6d4'], pattern: 'conic', surfaceMode: 'dark' },
  { name: 'Soft Frost', colors: ['#e0f2fe', '#f3e8ff', '#fce7f3'], pattern: 'aurora', surfaceMode: 'light' },
];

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
}

export function buildCustomBackdrop(config: CustomThemeConfig): ComputedBackdrop {
  const c0 = config.colors[0] ?? '#1e1b4b';
  const c1 = config.colors[1] ?? '#6d28d9';
  const c2 = config.colors[2] ?? '#be185d';
  const c3 = config.colors[3] ?? c1;
  const stops = config.colors.length >= 2 ? config.colors.join(', ') : `${c0}, ${c1}`;

  switch (config.pattern) {
    case 'solid':
      return {
        backgroundColor: c0,
        backgroundImage: 'none',
        backgroundSize: 'cover',
      };

    case 'linear':
      return {
        backgroundColor: c0,
        backgroundImage: `linear-gradient(${config.angle}deg, ${stops})`,
        backgroundSize: 'cover',
      };

    case 'radial':
      return {
        backgroundColor: c0,
        backgroundImage: `radial-gradient(circle at 20% 20%, ${stops})`,
        backgroundSize: 'cover',
      };

    case 'aurora':
      return {
        backgroundColor: c0,
        backgroundImage: [
          `radial-gradient(at 15% 20%, ${hexToRgba(c1, 0.85)} 0px, transparent 55%)`,
          `radial-gradient(at 85% 15%, ${hexToRgba(c2, 0.8)} 0px, transparent 50%)`,
          `radial-gradient(at 70% 85%, ${hexToRgba(c3, 0.75)} 0px, transparent 55%)`,
          `linear-gradient(160deg, ${c0}, ${hexToRgba(c1, 0.45)})`,
        ].join(', '),
        backgroundSize: 'cover',
      };

    case 'conic':
      return {
        backgroundColor: c0,
        backgroundImage: `conic-gradient(from ${config.angle}deg at 50% 50%, ${stops}, ${c0})`,
        backgroundSize: 'cover',
      };

    case 'geometric':
      return {
        backgroundColor: c0,
        backgroundImage: [
          'repeating-linear-gradient(0deg, rgba(255,255,255,0.06) 0px, rgba(255,255,255,0.06) 1px, transparent 1px, transparent 36px)',
          'repeating-linear-gradient(90deg, rgba(255,255,255,0.06) 0px, rgba(255,255,255,0.06) 1px, transparent 1px, transparent 36px)',
          `linear-gradient(${config.angle}deg, ${stops})`,
        ].join(', '),
        backgroundSize: '36px 36px, 36px 36px, cover',
      };

    case 'texture-tint': {
      const artUrl = TEXTURE_ART_URLS[config.textureId] ?? texture1;
      const tintStops = config.colors
        .slice(0, 3)
        .map((c) => hexToRgba(c, 0.68))
        .join(', ');
      return {
        backgroundColor: c0,
        backgroundImage: `linear-gradient(${config.angle}deg, ${tintStops}), url("${artUrl}")`,
        backgroundSize: 'cover, cover',
      };
    }
  }
}
