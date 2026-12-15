import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import PlanningView from '@/modules/planning/views/PlanningView.vue';
import { usePlanningStore } from '@/stores/planning';

describe('PlanningView (FIN-P17-S07)', () => {
  it('renders cash flow runway periods and liquidity breach banner', () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const store = usePlanningStore();
    vi.spyOn(store, 'fetchCashFlow').mockResolvedValue();
    vi.spyOn(store, 'fetchSafetyRules').mockResolvedValue();
    vi.spyOn(store, 'fetchScenarios').mockResolvedValue();

    store.cashFlow = {
      granularity: 'monthly',
      horizon_days: 90,
      date_from: '2026-12-15',
      date_to: '2027-03-14',
      base_currency_code: 'USD',
      starting_liquid_balance_base: '3000.0000',
      ending_projected_balance_base: '2500.0000',
      lowest_projected_balance_base: '800.0000',
      lowest_balance_date: '2027-01-05',
      first_negative_date: null,
      periods: [
        {
          period_label: '2026-12',
          date_from: '2026-12-15',
          date_to: '2026-12-31',
          opening_base: '3000.0000',
          inflows_base: '0.0000',
          outflows_base: '500.0000',
          net_flow_base: '-500.0000',
          closing_base: '2500.0000',
          min_balance_base: '2500.0000',
          is_negative: false,
        },
      ],
    };
    store.safetyMargin = {
      rule: {
        min_liquid_balance_base: '1000.0000',
        warning_buffer_days: 14,
        max_debt_to_income_percent: '40.00',
        min_emergency_months: 3,
      },
      base_currency_code: 'USD',
      lowest_projected_balance_base: '800.0000',
      lowest_balance_date: '2027-01-05',
      min_liquid_balance_base: '1000.0000',
      is_breached: true,
      breach_amount_base: '200.0000',
      first_breach_date: '2027-01-05',
      safety_status: 'breached',
    };

    const wrapper = mount(PlanningView, {
      global: {
        plugins: [pinia],
        stubs: { AppShell: { template: '<div><slot /></div>' } },
      },
    });

    expect(wrapper.text()).toContain('Cash Flow Forecasting & What-If Planning');
    expect(wrapper.text()).toContain('Liquidity Safety Floor Breached');
    expect(wrapper.text()).toContain('2026-12');
  });
});
