import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { apiClient } from '@/services/api/client';
import {
  DEFAULT_CUSTOM_THEME,
  isValidThemeId,
  type CustomThemeConfig,
  type PaletteSize,
  type ThemeId,
} from '@/types/money';
import {
  buildCustomBackdrop,
  getDefaultPatternForCount,
  isValidBackdropPattern,
} from '@/utils/backdrop';

export const UI_THEME_STORAGE_KEY = 'finora:ui:theme';
export const UI_CUSTOM_THEME_STORAGE_KEY = 'finora:ui:custom-theme';
export const UI_PRIVACY_BLUR_STORAGE_KEY = 'finora:ui:privacy-blur';
export const UI_SIDEBAR_COLLAPSED_STORAGE_KEY = 'finora:ui:sidebar-collapsed';

function readStorage(key: string): string | null {
  try {
    return typeof window !== 'undefined' && window.localStorage
      ? window.localStorage.getItem(key)
      : null;
  } catch {
    return null;
  }
}

function writeStorage(key: string, value: string): void {
  try {
    if (typeof window !== 'undefined' && window.localStorage) {
      window.localStorage.setItem(key, value);
    }
  } catch {
    // Ignore storage quota or restricted-mode errors cleanly
  }
}

function normalizeTheme(candidate: string | null | undefined): ThemeId {
  if (!candidate) {
    return 'theme1';
  }

  const stripped = candidate.startsWith('bg-') ? candidate.slice(3) : candidate;

  return isValidThemeId(stripped) ? stripped : 'theme1';
}

function clampPaletteSize(value: unknown, fallbackLength: number): PaletteSize {
  const num = typeof value === 'number' ? Math.round(value) : fallbackLength;
  if (num <= 1) return 1;
  if (num === 2) return 2;
  if (num === 3) return 3;
  if (num === 4) return 4;
  return 5;
}

function parseCustomTheme(raw: string | null): CustomThemeConfig {
  if (!raw) {
    return { ...DEFAULT_CUSTOM_THEME, colors: [...DEFAULT_CUSTOM_THEME.colors] };
  }

  try {
    const parsed = JSON.parse(raw) as Partial<CustomThemeConfig>;
    const rawColors =
      Array.isArray(parsed.colors) && parsed.colors.length >= 1
        ? parsed.colors.slice(0, 5).map((c) => (typeof c === 'string' && /^#[0-9a-fA-F]{6}$/.test(c) ? c : '#1e1b4b'))
        : [...DEFAULT_CUSTOM_THEME.colors];

    const colorCount = clampPaletteSize(parsed.colorCount, rawColors.length);
    const colors = [...rawColors];
    while (colors.length < colorCount) {
      colors.push(DEFAULT_CUSTOM_THEME.colors[colors.length % DEFAULT_CUSTOM_THEME.colors.length] ?? '#1e1b4b');
    }

    const pattern =
      typeof parsed.pattern === 'string' && isValidBackdropPattern(parsed.pattern)
        ? parsed.pattern
        : getDefaultPatternForCount(colorCount);

    return {
      backgroundSource: parsed.backgroundSource === 'image' ? 'image' : 'pattern',
      colorCount,
      pattern,
      colors,
      angle: typeof parsed.angle === 'number' ? Math.max(0, Math.min(360, Math.round(parsed.angle))) : 135,
      blurPx: typeof parsed.blurPx === 'number' ? Math.max(0, Math.min(32, Math.round(parsed.blurPx))) : 12,
      textureId: parsed.textureId ?? '1',
      hasCustomImage: Boolean(parsed.hasCustomImage),
      customImageVersion: typeof parsed.customImageVersion === 'number' ? parsed.customImageVersion : 0,
    };
  } catch {
    return { ...DEFAULT_CUSTOM_THEME, colors: [...DEFAULT_CUSTOM_THEME.colors] };
  }
}

function applyThemeToBody(
  activeTheme: ThemeId,
  custom: CustomThemeConfig,
  customImageUrl: string | null,
): void {
  if (typeof document === 'undefined' || !document.body) {
    return;
  }

  const clampedBlur = Math.max(0, Math.min(32, Math.round(custom.blurPx)));
  // Always apply glass blur across ALL background sources (presets, patterns, uploaded images).
  document.documentElement.style.setProperty('--fin-backdrop-blur', `${clampedBlur}px`);

  if (activeTheme === 'custom') {
    document.body.className = 'bg-theme bg-theme-custom';
    const backdrop = buildCustomBackdrop(custom, customImageUrl);
    document.body.style.backgroundColor = backdrop.backgroundColor;
    document.body.style.backgroundImage = backdrop.backgroundImage;
    document.body.style.backgroundSize = backdrop.backgroundSize;
    document.body.style.backgroundPosition = backdrop.backgroundPosition;
    return;
  }

  document.body.style.backgroundColor = '';
  document.body.style.backgroundImage = '';
  document.body.style.backgroundSize = '';
  document.body.style.backgroundPosition = '';
  document.body.className = `bg-theme bg-${activeTheme}`;
}

export const useUiStore = defineStore('ui', () => {
  const theme = ref<ThemeId>('theme1');
  const customTheme = ref<CustomThemeConfig>({
    ...DEFAULT_CUSTOM_THEME,
    colors: [...DEFAULT_CUSTOM_THEME.colors],
  });
  const customImageUrl = ref<string | null>(null);
  const customImageLoaded = ref<boolean>(false);
  const privacyBlur = ref<boolean>(false);
  const sidebarCollapsed = ref<boolean>(false);
  const mobileSidebarOpen = ref<boolean>(false);

  const isLightTheme = computed<boolean>(() => false);
  const privacyBlurEnabled = computed<boolean>(() => privacyBlur.value);
  const blurPx = computed<number>(() => customTheme.value.blurPx);

  function setCustomImageObjectUrl(nextUrl: string | null): void {
    if (customImageUrl.value && customImageUrl.value.startsWith('blob:') && customImageUrl.value !== nextUrl) {
      URL.revokeObjectURL(customImageUrl.value);
    }
    customImageUrl.value = nextUrl;
    customImageLoaded.value = true;
  }

  async function loadCustomBackgroundImage(force = false): Promise<string | null> {
    if (customImageLoaded.value && !force) {
      return customImageUrl.value;
    }

    try {
      const response = await apiClient.get<Blob>('/profile/theme-background', {
        responseType: 'blob',
      });
      if (response.data && response.data.size > 0) {
        const objectUrl = URL.createObjectURL(response.data);
        setCustomImageObjectUrl(objectUrl);
        if (!customTheme.value.hasCustomImage) {
          customTheme.value = { ...customTheme.value, hasCustomImage: true };
          writeStorage(UI_CUSTOM_THEME_STORAGE_KEY, JSON.stringify(customTheme.value));
        }
        applyThemeToBody(theme.value, customTheme.value, customImageUrl.value);
        return objectUrl;
      }
    } catch {
      // 404 when no custom image is uploaded — clear gracefully
      setCustomImageObjectUrl(null);
      if (customTheme.value.hasCustomImage) {
        customTheme.value = {
          ...customTheme.value,
          hasCustomImage: false,
          backgroundSource:
            customTheme.value.backgroundSource === 'image' ? 'pattern' : customTheme.value.backgroundSource,
        };
        writeStorage(UI_CUSTOM_THEME_STORAGE_KEY, JSON.stringify(customTheme.value));
        applyThemeToBody(theme.value, customTheme.value, null);
      }
    }

    return null;
  }

  function setTheme(nextTheme: string): void {
    const resolved = normalizeTheme(nextTheme);
    theme.value = resolved;
    writeStorage(UI_THEME_STORAGE_KEY, resolved);
    applyThemeToBody(resolved, customTheme.value, customImageUrl.value);
  }

  function setBlurPx(nextBlur: number): void {
    const clamped = Math.max(0, Math.min(32, Math.round(nextBlur)));
    customTheme.value = {
      ...customTheme.value,
      blurPx: clamped,
    };
    writeStorage(UI_CUSTOM_THEME_STORAGE_KEY, JSON.stringify(customTheme.value));
    applyThemeToBody(theme.value, customTheme.value, customImageUrl.value);
  }

  function updateCustomTheme(patch: Partial<CustomThemeConfig>): void {
    customTheme.value = {
      ...customTheme.value,
      ...patch,
      colors: patch.colors ? [...patch.colors] : [...customTheme.value.colors],
    };
    theme.value = 'custom';
    writeStorage(UI_THEME_STORAGE_KEY, 'custom');
    writeStorage(UI_CUSTOM_THEME_STORAGE_KEY, JSON.stringify(customTheme.value));
    applyThemeToBody('custom', customTheme.value, customImageUrl.value);
  }

  function applyThemeConfig(
    nextTheme: ThemeId,
    nextCustom: CustomThemeConfig,
    overrideImageUrl?: string | null,
  ): void {
    const resolved = normalizeTheme(nextTheme);
    theme.value = resolved;
    customTheme.value = {
      ...nextCustom,
      colors: [...nextCustom.colors],
    };
    if (overrideImageUrl !== undefined) {
      setCustomImageObjectUrl(overrideImageUrl);
    }
    writeStorage(UI_THEME_STORAGE_KEY, resolved);
    writeStorage(UI_CUSTOM_THEME_STORAGE_KEY, JSON.stringify(customTheme.value));
    applyThemeToBody(resolved, customTheme.value, customImageUrl.value);
  }

  function previewThemeDraft(
    draftTheme: ThemeId,
    draftCustom: CustomThemeConfig,
    previewImageUrl?: string | null,
  ): void {
    applyThemeToBody(
      normalizeTheme(draftTheme),
      draftCustom,
      previewImageUrl !== undefined ? previewImageUrl : customImageUrl.value,
    );
  }

  function cancelThemePreview(): void {
    applyThemeToBody(theme.value, customTheme.value, customImageUrl.value);
  }

  function resetThemeToDefault(): void {
    theme.value = 'theme1';
    customTheme.value = {
      ...DEFAULT_CUSTOM_THEME,
      colors: [...DEFAULT_CUSTOM_THEME.colors],
      hasCustomImage: customTheme.value.hasCustomImage,
      customImageVersion: customTheme.value.customImageVersion,
    };
    writeStorage(UI_THEME_STORAGE_KEY, 'theme1');
    writeStorage(UI_CUSTOM_THEME_STORAGE_KEY, JSON.stringify(customTheme.value));
    applyThemeToBody('theme1', customTheme.value, customImageUrl.value);
  }

  function setPrivacyBlur(enabled: boolean): void {
    privacyBlur.value = enabled;
    writeStorage(UI_PRIVACY_BLUR_STORAGE_KEY, enabled ? '1' : '0');
  }

  function togglePrivacyBlur(): void {
    setPrivacyBlur(!privacyBlur.value);
  }

  function toggleSidebar(): void {
    sidebarCollapsed.value = !sidebarCollapsed.value;
    writeStorage(UI_SIDEBAR_COLLAPSED_STORAGE_KEY, sidebarCollapsed.value ? '1' : '0');
  }

  function toggleMobileSidebar(force?: boolean): void {
    mobileSidebarOpen.value = typeof force === 'boolean' ? force : !mobileSidebarOpen.value;
  }

  function initFromStorage(): void {
    customTheme.value = parseCustomTheme(readStorage(UI_CUSTOM_THEME_STORAGE_KEY));
    const savedTheme = normalizeTheme(readStorage(UI_THEME_STORAGE_KEY));
    theme.value = savedTheme;
    applyThemeToBody(savedTheme, customTheme.value, customImageUrl.value);

    const savedBlur = readStorage(UI_PRIVACY_BLUR_STORAGE_KEY);
    if (savedBlur !== null) {
      privacyBlur.value = savedBlur === '1';
    }

    const savedSidebar = readStorage(UI_SIDEBAR_COLLAPSED_STORAGE_KEY);
    if (savedSidebar !== null) {
      sidebarCollapsed.value = savedSidebar === '1';
    }
  }

  return {
    theme,
    customTheme,
    customImageUrl,
    customImageLoaded,
    blurPx,
    privacyBlur,
    sidebarCollapsed,
    mobileSidebarOpen,
    isLightTheme,
    privacyBlurEnabled,
    setTheme,
    setBlurPx,
    updateCustomTheme,
    applyThemeConfig,
    previewThemeDraft,
    cancelThemePreview,
    resetThemeToDefault,
    loadCustomBackgroundImage,
    setCustomImageObjectUrl,
    setPrivacyBlur,
    togglePrivacyBlur,
    toggleSidebar,
    toggleMobileSidebar,
    initFromStorage,
  };
});
