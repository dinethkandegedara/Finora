import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import ActivityProfitabilityTab from '@/modules/activities/components/ActivityProfitabilityTab.vue';
import { useActivitiesStore } from '@/stores/activities';

describe('ActivityProfitabilityTab (FIN-P18-S11)', () => {
  it('renders unit-economics profitability and per-km maintenance reserve', () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const store = useActivitiesStore();
    vi.spyOn(store, 'fetchUnitEconomics').mockResolvedValue();
    vi.spyOn(store, 'fetchReserve').mockResolvedValue();

    store.activeEconomics = {
      activity_id: 1,
      name: 'Uber Eats Delivery',
      currency_code: 'USD',
      summary_count: 1,
      gross_revenue: '500.0000',
      operating_costs: '100.0000',
      net_profit: '400.0000',
      profit_margin_percent: '80.00',
      total_distance_km: '200.00',
      total_working_hours: '20.00',
      total_trips: 40,
      cost_per_km: '0.5000',
      revenue_per_km: '2.5000',
      cost_per_hour: '5.0000',
      net_profit_per_hour: '20.0000',
    };
    store.activeReserve = {
      vehicle_id: 1,
      currency_code: 'USD',
      maintenance_reserve_per_km: '0.0200',
      recommended_reserve_per_1000km: '20.0000',
      monthly_depreciation: '50.0000',
      component_breakdown: [],
    };

    const wrapper = mount(ActivityProfitabilityTab, { global: { plugins: [pinia] } });
    expect(wrapper.text()).toContain('80.00% margin');
    expect(wrapper.text()).toContain('0.5000 USD');
    expect(wrapper.text()).toContain('0.0200 USD');
  });
});
