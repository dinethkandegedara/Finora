import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it } from 'vitest';
import {
  UI_PRIVACY_BLUR_STORAGE_KEY,
  UI_THEME_STORAGE_KEY,
  useUiStore,
} from '@/stores/ui';
import { THEME_IDS } from '@/types/money';

describe('useUiStore 15+1 Theme Engine & Privacy Blur', () => {
  beforeEach(() => {
    window.localStorage.clear();
    document.body.className = '';
    setActivePinia(createPinia());
  });

  it('switches cleanly across all 15 dark themes and theme-light and syncs document.body', () => {
    const ui = useUiStore();

    for (const themeId of THEME_IDS) {
      if (themeId === 'custom') {
        continue;
      }

      ui.setTheme(themeId);

      expect(ui.theme).toBe(themeId);
      expect(document.body.classList.contains('bg-theme')).toBe(true);
      expect(document.body.classList.contains(`bg-${themeId}`)).toBe(true);
      expect(window.localStorage.getItem(UI_THEME_STORAGE_KEY)).toBe(themeId);
    }

    expect(ui.isLightTheme).toBe(true);
  });

  it('builds and persists custom multi-color patterns and clears inline styles on preset switch', () => {
    const ui = useUiStore();

    ui.updateCustomTheme({
      pattern: 'linear',
      colors: ['#0f172a', '#6d28d9', '#be185d'],
      angle: 90,
      blurPx: 16,
      surfaceMode: 'dark',
    });

    expect(ui.theme).toBe('custom');
    expect(document.body.style.backgroundImage).toContain('linear-gradient(90deg');
    expect(document.documentElement.style.getPropertyValue('--fin-backdrop-blur')).toBe('16px');

    ui.setTheme('theme7');
    expect(ui.theme).toBe('theme7');
    expect(document.body.style.backgroundImage).toBe('');
  });

  it('normalizes bg-prefixed themes and falls back to theme1 for invalid theme ids', () => {
    const ui = useUiStore();

    ui.setTheme('bg-theme7');
    expect(ui.theme).toBe('theme7');
    expect(document.body.className).toBe('bg-theme bg-theme7');

    ui.setTheme('malicious-theme-xyz');
    expect(ui.theme).toBe('theme1');
    expect(document.body.className).toBe('bg-theme bg-theme1');
  });

  it('hydrates persisted theme and privacyBlur from localStorage across reloads', () => {
    window.localStorage.setItem(UI_THEME_STORAGE_KEY, 'theme12');
    window.localStorage.setItem(UI_PRIVACY_BLUR_STORAGE_KEY, '1');

    const ui = useUiStore();
    ui.initFromStorage();

    expect(ui.theme).toBe('theme12');
    expect(document.body.className).toBe('bg-theme bg-theme12');
    expect(ui.privacyBlur).toBe(true);
    expect(ui.privacyBlurEnabled).toBe(true);
  });

  it('toggles privacyBlur, sidebarCollapsed, mobileSidebarOpen and themeDrawerOpen', () => {
    const ui = useUiStore();

    ui.togglePrivacyBlur();
    expect(ui.privacyBlur).toBe(true);
    expect(window.localStorage.getItem(UI_PRIVACY_BLUR_STORAGE_KEY)).toBe('1');

    ui.toggleSidebar();
    expect(ui.sidebarCollapsed).toBe(true);

    ui.toggleMobileSidebar(true);
    expect(ui.mobileSidebarOpen).toBe(true);

    ui.toggleThemeDrawer(true);
    expect(ui.themeDrawerOpen).toBe(true);
  });
});
