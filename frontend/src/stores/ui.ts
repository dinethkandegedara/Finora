import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import {
  DEFAULT_CUSTOM_THEME,
  isValidThemeId,
  type CustomThemeConfig,
  type ThemeId,
} from '@/types/money';
import { buildCustomBackdrop } from '@/utils/backdrop';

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

function parseCustomTheme(raw: string | null): CustomThemeConfig {
  if (!raw) {
    return { ...DEFAULT_CUSTOM_THEME, colors: [...DEFAULT_CUSTOM_THEME.colors] };
  }

  try {
    const parsed = JSON.parse(raw) as Partial<CustomThemeConfig>;
    return {
      surfaceMode: parsed.surfaceMode === 'light' ? 'light' : 'dark',
      pattern: parsed.pattern ?? DEFAULT_CUSTOM_THEME.pattern,
      colors:
        Array.isArray(parsed.colors) && parsed.colors.length >= 1
          ? parsed.colors.slice(0, 4).map((c) => (typeof c === 'string' ? c : '#1e1b4b'))
          : [...DEFAULT_CUSTOM_THEME.colors],
      angle: typeof parsed.angle === 'number' ? Math.max(0, Math.min(360, parsed.angle)) : 135,
      blurPx: typeof parsed.blurPx === 'number' ? Math.max(0, Math.min(24, parsed.blurPx)) : 12,
      textureId: parsed.textureId ?? '1',
    };
  } catch {
    return { ...DEFAULT_CUSTOM_THEME, colors: [...DEFAULT_CUSTOM_THEME.colors] };
  }
}

function applyThemeToBody(activeTheme: ThemeId, custom: CustomThemeConfig): void {
  if (typeof document === 'undefined' || !document.body) {
    return;
  }

  if (activeTheme === 'custom') {
    const surfaceClass = custom.surfaceMode === 'light' ? 'bg-theme-light' : 'bg-theme-custom';
    document.body.className = `bg-theme ${surfaceClass}`;
    const backdrop = buildCustomBackdrop(custom);
    document.body.style.backgroundColor = backdrop.backgroundColor;
    document.body.style.backgroundImage = backdrop.backgroundImage;
    document.body.style.backgroundSize = backdrop.backgroundSize;
    document.documentElement.style.setProperty('--fin-backdrop-blur', `${custom.blurPx}px`);
    return;
  }

  document.body.style.backgroundColor = '';
  document.body.style.backgroundImage = '';
  document.body.style.backgroundSize = '';
  document.documentElement.style.removeProperty('--fin-backdrop-blur');
  document.body.className = `bg-theme bg-${activeTheme}`;
}

export const useUiStore = defineStore('ui', () => {
  const theme = ref<ThemeId>('theme1');
  const customTheme = ref<CustomThemeConfig>({
    ...DEFAULT_CUSTOM_THEME,
    colors: [...DEFAULT_CUSTOM_THEME.colors],
  });
  const privacyBlur = ref<boolean>(false);
  const sidebarCollapsed = ref<boolean>(false);
  const mobileSidebarOpen = ref<boolean>(false);
  const themeDrawerOpen = ref<boolean>(false);

  const isLightTheme = computed<boolean>(
    () =>
      theme.value === 'theme-light' ||
      (theme.value === 'custom' && customTheme.value.surfaceMode === 'light'),
  );
  const privacyBlurEnabled = computed<boolean>(() => privacyBlur.value);

  function setTheme(nextTheme: string): void {
    const resolved = normalizeTheme(nextTheme);
    theme.value = resolved;
    writeStorage(UI_THEME_STORAGE_KEY, resolved);
    applyThemeToBody(resolved, customTheme.value);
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
    applyThemeToBody('custom', customTheme.value);
  }

  function resetCustomTheme(): void {
    updateCustomTheme({
      ...DEFAULT_CUSTOM_THEME,
      colors: [...DEFAULT_CUSTOM_THEME.colors],
    });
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

  function toggleThemeDrawer(force?: boolean): void {
    themeDrawerOpen.value = typeof force === 'boolean' ? force : !themeDrawerOpen.value;
  }

  function initFromStorage(): void {
    customTheme.value = parseCustomTheme(readStorage(UI_CUSTOM_THEME_STORAGE_KEY));
    const savedTheme = normalizeTheme(readStorage(UI_THEME_STORAGE_KEY));
    theme.value = savedTheme;
    applyThemeToBody(savedTheme, customTheme.value);

    privacyBlur.value = readStorage(UI_PRIVACY_BLUR_STORAGE_KEY) === '1';
    sidebarCollapsed.value = readStorage(UI_SIDEBAR_COLLAPSED_STORAGE_KEY) === '1';
  }

  return {
    theme,
    customTheme,
    isLightTheme,
    privacyBlur,
    privacyBlurEnabled,
    sidebarCollapsed,
    mobileSidebarOpen,
    themeDrawerOpen,
    setTheme,
    updateCustomTheme,
    resetCustomTheme,
    setPrivacyBlur,
    togglePrivacyBlur,
    toggleSidebar,
    toggleMobileSidebar,
    toggleThemeDrawer,
    initFromStorage,
  };
});
