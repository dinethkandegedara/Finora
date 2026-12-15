import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it } from 'vitest';
import EmergencyFundReadinessCard from '@/modules/goals/components/EmergencyFundReadinessCard.vue';
import { useGoalsStore } from '@/stores/goals';

describe('EmergencyFundReadinessCard (FIN-P16-S09)', () => {
  it('renders months covered and solid readiness tier', () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const store = useGoalsStore();
    store.emergencyReadiness = {
      base_currency_code: 'USD',
      lookback_months: 6,
      requires_manual_baseline: false,
      average_monthly_essential_expenses_base: '2000.0000',
      emergency_fund_balance_base: '8400.0000',
      months_covered: '4.20',
      readiness_tier: 'solid',
      target_3_months_base: '6000.0000',
      target_6_months_base: '12000.0000',
      target_12_months_base: '24000.0000',
      gap_to_6_months_base: '3600.0000',
    };

    const wrapper = mount(EmergencyFundReadinessCard, { global: { plugins: [pinia] } });
    expect(wrapper.text()).toContain('4.20 Months');
    expect(wrapper.text()).toContain('Solid (3–6m)');
  });

  it('shows starter baseline prompt when requires_manual_baseline is true', () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const store = useGoalsStore();
    store.emergencyReadiness = {
      base_currency_code: 'USD',
      lookback_months: 6,
      requires_manual_baseline: true,
      average_monthly_essential_expenses_base: '0.0000',
      emergency_fund_balance_base: '0.0000',
      months_covered: null,
      readiness_tier: 'critical',
      target_3_months_base: '0.0000',
      target_6_months_base: '0.0000',
      target_12_months_base: '0.0000',
      gap_to_6_months_base: '0.0000',
    };

    const wrapper = mount(EmergencyFundReadinessCard, { global: { plugins: [pinia] } });
    expect(wrapper.text()).toContain('Log essential living expenses');
  });
});
