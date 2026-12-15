import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import GoalProjectionSimulatorCard from '@/modules/goals/components/GoalProjectionSimulatorCard.vue';
import { useGoalsStore } from '@/stores/goals';

describe('GoalProjectionSimulatorCard (FIN-P16-S10)', () => {
  it('renders projected completion date and adopts simulated monthly contribution', async () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const store = useGoalsStore();
    store.activeProjection = {
      goal_id: 1,
      currency_code: 'USD',
      target_amount: '10000.0000',
      current_amount: '2000.0000',
      remaining_amount: '8000.0000',
      progress_percent: '20.00',
      months_remaining: 10,
      required_monthly_contribution: '800.0000',
      required_weekly_contribution: '200.0000',
      historical_monthly_pace: '500.0000',
      effective_monthly_pace: '500.0000',
      projected_months_to_complete: 16,
      projected_completion_date: '2028-04-15',
      pace_status: 'behind_schedule',
      monthly_shortfall: '300.0000',
    };
    const adjustSpy = vi.spyOn(store, 'adjustGoal').mockResolvedValue();

    const wrapper = mount(GoalProjectionSimulatorCard, {
      props: {
        goal: {
          id: 1,
          name: 'Emergency Fund',
          goal_type: 'emergency_fund',
          currency_code: 'USD',
          target_amount: '10000.0000',
          current_amount: '2000.0000',
          target_date: '2027-10-15',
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
      },
      global: { plugins: [pinia] },
    });

    expect(wrapper.text()).toContain('2028-04-15');
    expect(wrapper.text()).toContain('behind schedule');

    const adoptBtn = wrapper
      .findAll('button')
      .find((b) => b.text().includes('Adopt as Planned Monthly Contribution'));
    expect(adoptBtn).toBeDefined();
    await adoptBtn!.trigger('click');

    expect(adjustSpy).toHaveBeenCalledWith(1, { planned_monthly_contribution: '500' });
  });
});
