import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import GoalsView from '@/modules/goals/views/GoalsView.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useGoalsStore } from '@/stores/goals';
import { useLiabilitiesStore } from '@/stores/liabilities';

describe('GoalsView (FIN-P16-S07)', () => {
  it('renders priority-ordered goal cards and KPI strip', async () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/goals', name: 'goals.index', component: GoalsView },
        { path: '/goals/:id', name: 'goals.detail', component: { template: '<div />' } },
      ],
    });
    await router.push('/goals');
    await router.isReady();

    const goalsStore = useGoalsStore();
    vi.spyOn(goalsStore, 'fetchGoals').mockResolvedValue([]);
    vi.spyOn(goalsStore, 'fetchEmergencyReadiness').mockResolvedValue();
    vi.spyOn(useAccountsStore(), 'fetchAccounts').mockResolvedValue([]);
    vi.spyOn(useLiabilitiesStore(), 'fetchLiabilities').mockResolvedValue([]);

    goalsStore.goals = [
      {
        id: 2,
        name: 'Vacation Fund',
        goal_type: 'short_term_savings',
        currency_code: 'USD',
        target_amount: '3000.0000',
        current_amount: '1000.0000',
        target_date: '2027-06-01',
        priority: 3,
        planned_monthly_contribution: '200.0000',
        linked_liability_id: null,
        emergency_months_target: null,
        icon_key: 'zmdi-flag',
        color_token: '#04b962',
        status: 'active',
        completed_at: null,
        notes: null,
      },
      {
        id: 1,
        name: 'Emergency Fund',
        goal_type: 'emergency_fund',
        currency_code: 'USD',
        target_amount: '10000.0000',
        current_amount: '5000.0000',
        target_date: '2027-12-31',
        priority: 1,
        planned_monthly_contribution: '500.0000',
        linked_liability_id: null,
        emergency_months_target: 6,
        icon_key: 'zmdi-shield-check',
        color_token: '#04b962',
        status: 'active',
        completed_at: null,
        notes: null,
      },
    ];

    const wrapper = mount(GoalsView, {
      global: {
        plugins: [pinia, router],
        stubs: { AppShell: { template: '<div><slot /></div>' } },
      },
    });

    const text = wrapper.text();
    expect(text).toContain('Savings & Financial Goals');
    expect(text).toContain('Emergency Fund');
    expect(text).toContain('Vacation Fund');
    // Priority #1 Emergency Fund appears before Priority #3 Vacation Fund
    expect(text.indexOf('Emergency Fund')).toBeLessThan(text.indexOf('Vacation Fund'));
  });
});
