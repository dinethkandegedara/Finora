import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it } from 'vitest';
import {
  UI_PRIVACY_BLUR_STORAGE_KEY,
  UI_THEME_STORAGE_KEY,
  useUiStore,
} from '@/stores/ui';
import { PRESET_THEME_IDS } from '@/types/money';

describe('useUiStore Gaussian Presets, Custom Studio & Glass Blur', () => {
  beforeEach(() => {
    window.localStorage.clear();
    document.body.className = '';
    document.documentElement.style.removeProperty('--fin-backdrop-blur');
    setActivePinia(createPinia());
  });

  it('switches cleanly across all 12 curated dark Gaussian presets and syncs document.body', () => {
    const ui = useUiStore();

    for (const themeId of PRESET_THEME_IDS) {
      ui.setTheme(themeId);

      expect(ui.theme).toBe(themeId);
      expect(document.body.classList.contains('bg-theme')).toBe(true);
      expect(document.body.classList.contains(`bg-${themeId}`)).toBe(true);
      expect(window.localStorage.getItem(UI_THEME_STORAGE_KEY)).toBe(themeId);
    }

    expect(ui.isLightTheme).toBe(false);
  });

  it('applies --fin-backdrop-blur consistently on both custom studio and Gaussian presets', () => {
    const ui = useUiStore();

    ui.updateCustomTheme({
      backgroundSource: 'pattern',
      colorCount: 3,
      pattern: 'triadic-aurora',
      colors: ['#0f172a', '#6d28d9', '#0f766e'],
      angle: 120,
      blurPx: 22,
    });

    expect(ui.theme).toBe('custom');
    expect(document.body.style.backgroundImage).toContain('radial-gradient');
    expect(document.documentElement.style.getPropertyValue('--fin-backdrop-blur')).toBe('22px');

    // Switching to a Gaussian preset MUST preserve the user's glass blur setting
    ui.setTheme('theme7');
    expect(ui.theme).toBe('theme7');
    expect(document.body.style.backgroundImage).toBe('');
    expect(document.documentElement.style.getPropertyValue('--fin-backdrop-blur')).toBe('22px');
  });

  it('supports live previewing and cancelling without overwriting saved theme state', () => {
    const ui = useUiStore();
    ui.setTheme('theme2');
    ui.setBlurPx(10);

    ui.previewThemeDraft('theme9', {
      ...ui.customTheme,
      blurPx: 28,
    });

    expect(document.body.className).toBe('bg-theme bg-theme9');
    expect(document.documentElement.style.getPropertyValue('--fin-backdrop-blur')).toBe('28px');
    expect(ui.theme).toBe('theme2');

    ui.cancelThemePreview();
    expect(document.body.className).toBe('bg-theme bg-theme2');
    expect(document.documentElement.style.getPropertyValue('--fin-backdrop-blur')).toBe('10px');
  });

  it('normalizes bg-prefixed themes and migrates removed legacy themes to theme1', () => {
    const ui = useUiStore();

    ui.setTheme('bg-theme7');
    expect(ui.theme).toBe('theme7');
    expect(document.body.className).toBe('bg-theme bg-theme7');

    ui.setTheme('theme-light');
    expect(ui.theme).toBe('theme1');
    expect(document.body.className).toBe('bg-theme bg-theme1');

    ui.setTheme('malicious-theme-xyz');
    expect(ui.theme).toBe('theme1');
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

  it('toggles privacyBlur, sidebarCollapsed, and mobileSidebarOpen', () => {
    const ui = useUiStore();

    ui.togglePrivacyBlur();
    expect(ui.privacyBlur).toBe(true);
    expect(window.localStorage.getItem(UI_PRIVACY_BLUR_STORAGE_KEY)).toBe('1');

    ui.toggleSidebar();
    expect(ui.sidebarCollapsed).toBe(true);

    ui.toggleMobileSidebar(true);
    expect(ui.mobileSidebarOpen).toBe(true);
  });
});
