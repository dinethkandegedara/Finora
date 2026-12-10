import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import App from '@/App.vue';
import HomePlaceholderView from '@/modules/dashboard/views/HomePlaceholderView.vue';
import { useUiStore } from '@/stores/ui';
import type { DecimalString, MonetaryValue } from '@/types/money';

describe('Finora frontend scaffold smoke test', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
  });

  it('initializes Pinia useUiStore with default theme and privacy blur state', () => {
    const ui = useUiStore();

    expect(ui.theme).toBe('bg-theme1');
    expect(ui.privacyBlurEnabled).toBe(false);

    ui.togglePrivacyBlur();
    expect(ui.privacyBlurEnabled).toBe(true);

    ui.setTheme('bg-theme-light');
    expect(ui.theme).toBe('bg-theme-light');
  });

  it('mounts root App.vue with Vue Router and renders Finora heading', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/', name: 'home', component: HomePlaceholderView }],
    });

    await router.push('/');
    await router.isReady();

    const wrapper = mount(App, {
      global: {
        plugins: [createPinia(), router],
      },
    });

    expect(wrapper.text()).toContain('Finora');
  });

  it('preserves MonetaryValue as DecimalString', () => {
    const amount: DecimalString = '12500.50';
    const money: MonetaryValue = {
      amount,
      currency_code: 'LKR',
      minor_unit_scale: 2,
    };

    expect(typeof money.amount).toBe('string');
    expect(money.amount).toBe('12500.50');
  });
});
