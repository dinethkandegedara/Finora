import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import GoalDetailView from '@/modules/goals/views/GoalDetailView.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useGoalsStore } from '@/stores/goals';

describe('GoalDetailView (FIN-P16-S08)', () => {
  it('renders funding accounts breakdown, milestone timeline, and contribution history', async () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/goals', name: 'goals.index', component: { template: '<div />' } },
        { path: '/goals/:id', name: 'goals.detail', component: GoalDetailView },
      ],
    });
    await router.push('/goals/1');
    await router.isReady();

    const goalsStore = useGoalsStore();
    vi.spyOn(goalsStore, 'fetchGoalDetail').mockResolvedValue({} as never);
    vi.spyOn(goalsStore, 'fetchProjection').mockResolvedValue({} as never);
    vi.spyOn(useAccountsStore(), 'fetchAccounts').mockResolvedValue([]);

    goalsStore.activeGoal = {
      id: 1,
      name: 'House Deposit',
      goal_type: 'property',
      currency_code: 'USD',
      target_amount: '20000.0000',
      current_amount: '5000.0000',
      target_date: '2028-01-01',
      priority: 1,
      planned_monthly_contribution: '1000.0000',
      linked_liability_id: null,
      emergency_months_target: null,
      icon_key: 'zmdi-home',
      color_token: '#04b962',
      status: 'active',
      completed_at: null,
      notes: null,
      funding_accounts: [
        {
          id: 10,
          financial_goal_id: 1,
          financial_account_id: 5,
          earmarked_amount: '5000.0000',
          financial_account: {
            id: 5,
            name: 'High-Yield Savings',
            currency_code: 'USD',
            current_balance: '12000.0000',
          },
        },
      ],
      milestones: [
        {
          id: 100,
          financial_goal_id: 1,
          title: '25% Milestone',
          target_amount: '5000.0000',
          target_percent: '25.00',
          is_reached: true,
          reached_at: '2026-12-10T00:00:00Z',
          is_system_default: true,
        },
      ],
      contributions: [
        {
          id: 200,
          financial_goal_id: 1,
          financial_account_id: 5,
          linked_transaction_id: null,
          contribution_type: 'earmark',
          amount: '5000.0000',
          contribution_date: '2026-12-10',
          notes: 'Initial deposit',
        },
      ],
    };

    const wrapper = mount(GoalDetailView, {
      global: {
        plugins: [pinia, router],
        stubs: { AppShell: { template: '<div><slot /></div>' } },
      },
    });

    expect(wrapper.text()).toContain('House Deposit');
    expect(wrapper.text()).toContain('High-Yield Savings');
    expect(wrapper.text()).toContain('25% Milestone');
    expect(wrapper.text()).toContain('Initial deposit');
  });
});
