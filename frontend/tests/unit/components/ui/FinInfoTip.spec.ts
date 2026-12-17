import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import FinInfoTip from '@/components/ui/FinInfoTip.vue';
import { useEducationStore } from '@/stores/education';

async function createTestRouter() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: { template: '<div>Home</div>' } },
      { path: '/help/:slug', component: { template: '<div>Help</div>' } },
    ],
  });
  await router.push('/');
  await router.isReady();
  return router;
}

describe('FinInfoTip contextual help popover', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
  });

  it('opens on hover/focus, toggles on click/tap, renders helpSlug link, and closes on Escape', async () => {
    const router = await createTestRouter();
    const wrapper = mount(FinInfoTip, {
      props: {
        title: 'Net Worth',
        text: 'Total assets minus total liabilities without double-counting.',
        helpSlug: 'assets-net-worth',
      },
      global: { plugins: [router] },
      attachTo: document.body,
    });

    const trigger = wrapper.get('[data-testid="fin-info-tip-trigger"]');
    expect(trigger.attributes('aria-expanded')).toBe('false');

    // Desktop hover opens popover
    await trigger.trigger('mouseenter');
    await wrapper.vm.$nextTick();
    expect(trigger.attributes('aria-expanded')).toBe('true');

    const popover = document.body.querySelector('[data-testid="fin-info-tip-popover"]');
    expect(popover).not.toBeNull();
    expect(popover?.textContent).toContain('Net Worth');
    expect(popover?.textContent).toContain('Total assets minus total liabilities');

    const link = document.body.querySelector('[data-testid="fin-info-tip-link"]');
    expect(link?.getAttribute('href')).toBe('/help/assets-net-worth');

    // Escape closes popover cleanly
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    await wrapper.vm.$nextTick();
    expect(trigger.attributes('aria-expanded')).toBe('false');

    // Touch tap toggles open and closed
    await trigger.trigger('click');
    await wrapper.vm.$nextTick();
    expect(trigger.attributes('aria-expanded')).toBe('true');

    await trigger.trigger('click');
    await wrapper.vm.$nextTick();
    expect(trigger.attributes('aria-expanded')).toBe('false');

    wrapper.unmount();
  });

  it('hides trigger when user disables show_info_tips unless forceShow is true', async () => {
    const router = await createTestRouter();
    const education = useEducationStore();
    education.state.help_preferences.show_info_tips = false;

    const hiddenWrapper = mount(FinInfoTip, {
      props: { text: 'Sample tip' },
      global: { plugins: [router] },
    });
    expect(hiddenWrapper.find('[data-testid="fin-info-tip-trigger"]').exists()).toBe(false);

    const forcedWrapper = mount(FinInfoTip, {
      props: { text: 'Sample tip', forceShow: true },
      global: { plugins: [router] },
    });
    expect(forcedWrapper.find('[data-testid="fin-info-tip-trigger"]').exists()).toBe(true);
  });
});
