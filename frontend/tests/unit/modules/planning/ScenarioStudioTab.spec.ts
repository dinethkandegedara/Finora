import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it } from 'vitest';
import ScenarioStudioTab from '@/modules/planning/components/ScenarioStudioTab.vue';
import { usePlanningStore } from '@/stores/planning';

describe('ScenarioStudioTab (FIN-P17-S10)', () => {
  it('renders saved scenarios and side-by-side comparison matrix', () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const store = usePlanningStore();
    store.scenarios = [
      {
        id: 1,
        name: 'Bonus Inflow',
        description: null,
        horizon_days: 90,
        adjustments: [
          {
            title: 'Year-End Bonus',
            direction: 'inflow',
            amount: '1500.0000',
            frequency: 'once',
            effective_date: '2026-12-20',
          },
        ],
      },
    ];
    store.comparison = {
      horizon_days: 90,
      base_currency_code: 'USD',
      baseline: {
        name: 'Baseline (Current Plan)',
        ending_projected_balance_base: '5000.0000',
        lowest_projected_balance_base: '5000.0000',
        first_negative_date: null,
      },
      scenarios: [
        {
          scenario_id: 1,
          name: 'Bonus Inflow',
          ending_projected_balance_base: '6500.0000',
          lowest_projected_balance_base: '5000.0000',
          first_negative_date: null,
          ending_delta_vs_baseline_base: '1500.0000',
          lowest_delta_vs_baseline_base: '0.0000',
        },
      ],
    };

    const wrapper = mount(ScenarioStudioTab, {
      props: { defaultCurrency: 'USD' },
      global: { plugins: [pinia] },
    });

    expect(wrapper.text()).toContain('What-If Scenario Studio');
    expect(wrapper.text()).toContain('Side-by-Side Scenario Comparison Matrix');
    expect(wrapper.text()).toContain('Bonus Inflow');
  });
});
