import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { isValidThemeId, type ThemeId } from '@/types/money';

export const UI_THEME_STORAGE_KEY = 'finora:ui:theme';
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

function applyThemeToBody(activeTheme: ThemeId): void {
  if (typeof document === 'undefined' || !document.body) {
    return;
  }

  document.body.className = `bg-theme bg-${activeTheme}`;
}

export const useUiStore = defineStore('ui', () => {
  const theme = ref<ThemeId>('theme1');
  const privacyBlur = ref<boolean>(false);
  const sidebarCollapsed = ref<boolean>(false);
  const mobileSidebarOpen = ref<boolean>(false);
  const themeDrawerOpen = ref<boolean>(false);

  const isLightTheme = computed<boolean>(() => theme.value === 'theme-light');
  const privacyBlurEnabled = computed<boolean>(() => privacyBlur.value);

  function setTheme(nextTheme: string): void {
    const resolved = normalizeTheme(nextTheme);
    theme.value = resolved;
    writeStorage(UI_THEME_STORAGE_KEY, resolved);
    applyThemeToBody(resolved);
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
    const savedTheme = normalizeTheme(readStorage(UI_THEME_STORAGE_KEY));
    theme.value = savedTheme;
    applyThemeToBody(savedTheme);

    privacyBlur.value = readStorage(UI_PRIVACY_BLUR_STORAGE_KEY) === '1';
    sidebarCollapsed.value = readStorage(UI_SIDEBAR_COLLAPSED_STORAGE_KEY) === '1';
  }

  return {
    theme,
    isLightTheme,
    privacyBlur,
    privacyBlurEnabled,
    sidebarCollapsed,
    mobileSidebarOpen,
    themeDrawerOpen,
    setTheme,
    setPrivacyBlur,
    togglePrivacyBlur,
    toggleSidebar,
    toggleMobileSidebar,
    toggleThemeDrawer,
    initFromStorage,
  };
});
