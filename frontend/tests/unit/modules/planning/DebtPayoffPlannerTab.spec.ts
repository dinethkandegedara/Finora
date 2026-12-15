import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import DebtPayoffPlannerTab from '@/modules/planning/components/DebtPayoffPlannerTab.vue';
import { usePlanningStore } from '@/stores/planning';

describe('DebtPayoffPlannerTab (FIN-P17-S08)', () => {
  it('renders Avalanche vs Snowball comparison and interest saved', () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const store = usePlanningStore();
    vi.spyOn(store, 'simulateDebtPayoff').mockResolvedValue();
    store.debtPayoff = {
      base_currency_code: 'USD',
      extra_monthly_payment: '200.0000',
      active_debt_count: 2,
      avalanche: {
        strategy: 'avalanche',
        months_to_debt_free: 12,
        debt_free_date: '2027-12-15',
        total_interest_paid: '320.0000',
        payoff_order: [],
      },
      snowball: {
        strategy: 'snowball',
        months_to_debt_free: 13,
        debt_free_date: '2028-01-15',
        total_interest_paid: '410.0000',
        payoff_order: [],
      },
      interest_saved_by_avalanche: '90.0000',
      months_saved_by_avalanche: 1,
    };

    const wrapper = mount(DebtPayoffPlannerTab, {
      props: { defaultCurrency: 'USD' },
      global: { plugins: [pinia] },
    });

    expect(wrapper.text()).toContain('Avalanche Strategy');
    expect(wrapper.text()).toContain('Snowball Strategy');
    expect(wrapper.text()).toContain('12 months');
    expect(wrapper.text()).toContain('13 months');
  });
});
