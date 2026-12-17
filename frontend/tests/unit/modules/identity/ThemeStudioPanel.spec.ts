import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it } from 'vitest';
import ThemeStudioPanel from '@/modules/identity/components/ThemeStudioPanel.vue';
import { useUiStore } from '@/stores/ui';
import { GAUSSIAN_PRESETS } from '@/utils/backdrop';

describe('ThemeStudioPanel', () => {
  beforeEach(() => {
    window.localStorage.clear();
    document.body.className = '';
    document.documentElement.style.removeProperty('--fin-backdrop-blur');
    setActivePinia(createPinia());
  });

  it('renders exactly two sections (Presets and Custom Studio) with curated Gaussian presets', async () => {
    const wrapper = mount(ThemeStudioPanel);

    expect(wrapper.find('[data-testid="theme-tab-presets"]').exists()).toBe(true);
    expect(wrapper.find('[data-testid="theme-tab-studio"]').exists()).toBe(true);
    expect(wrapper.find('[data-testid="theme-presets-section"]').exists()).toBe(true);

    // Ensure no light theme or numbered "(1-6)" labels exist
    expect(wrapper.text()).not.toContain('Light Theme');
    expect(wrapper.text()).not.toContain('(1–6)');
    expect(wrapper.text()).not.toContain('(1-6)');

    for (const preset of GAUSSIAN_PRESETS) {
      expect(wrapper.find(`[data-testid="preset-card-${preset.id}"]`).exists()).toBe(true);
    }

    // Switch to Custom Studio
    await wrapper.find('[data-testid="theme-tab-studio"]').trigger('click');
    expect(wrapper.find('[data-testid="theme-custom-studio-section"]').exists()).toBe(true);
  });

  it('updates --fin-backdrop-blur immediately on slider change and reverts on Cancel', async () => {
    const ui = useUiStore();
    ui.setTheme('theme1');
    ui.setBlurPx(12);

    const wrapper = mount(ThemeStudioPanel);
    await wrapper.find('[data-testid="theme-tab-studio"]').trigger('click');

    const slider = wrapper.find('[data-testid="glass-blur-slider"]');
    await slider.setValue('26');

    expect(wrapper.find('[data-testid="glass-blur-value"]').text()).toBe('26px');
    expect(document.documentElement.style.getPropertyValue('--fin-backdrop-blur')).toBe('26px');
    // Saved store state is untouched until Apply
    expect(ui.blurPx).toBe(12);

    // Cancel reverts live preview cleanly
    await wrapper.find('[data-testid="theme-cancel-btn"]').trigger('click');
    expect(document.documentElement.style.getPropertyValue('--fin-backdrop-blur')).toBe('12px');
  });

  it('supports 1 to 5 palette colors and applies customized theme', async () => {
    const ui = useUiStore();
    const wrapper = mount(ThemeStudioPanel);

    await wrapper.find('[data-testid="theme-tab-studio"]').trigger('click');
    await wrapper.find('[data-testid="color-count-5"]').trigger('click');
    expect(wrapper.findAll('input[type="color"]')).toHaveLength(5);

    await wrapper.find('[data-testid="color-count-2"]').trigger('click');
    expect(wrapper.findAll('input[type="color"]')).toHaveLength(2);

    await wrapper.find('[data-testid="theme-apply-btn"]').trigger('click');
    expect(ui.theme).toBe('custom');
    expect(ui.customTheme.colorCount).toBe(2);
  });
});
