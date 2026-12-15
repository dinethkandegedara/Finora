import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it } from 'vitest';
import AffordabilityTab from '@/modules/planning/components/AffordabilityTab.vue';
import { usePlanningStore } from '@/stores/planning';

describe('AffordabilityTab (FIN-P17-S09)', () => {
  it('renders affordability verdict and recommendation', () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const store = usePlanningStore();
    store.affordability = {
      item_name: 'Laptop',
      payment_mode: 'cash',
      purchase_price: '1500.0000',
      base_currency_code: 'USD',
      verdict: 'tight_margin',
      causes_negative_balance: false,
      breaches_safety_floor: true,
      safety_floor_base: '1000.0000',
      baseline_lowest_balance_base: '2000.0000',
      post_purchase_lowest_balance_base: '500.0000',
      recommendation: 'You can cover Laptop, but it breaches your minimum safety floor.',
    };

    const wrapper = mount(AffordabilityTab, {
      props: { defaultCurrency: 'USD' },
      global: { plugins: [pinia] },
    });

    expect(wrapper.text()).toContain('TIGHT MARGIN');
    expect(wrapper.text()).toContain('Laptop');
  });
});
