import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import BudgetAllocationWorksheetTab from '@/modules/budgets/components/BudgetAllocationWorksheetTab.vue';
import UnallocatedFundsBanner from '@/modules/budgets/components/UnallocatedFundsBanner.vue';
import { apiClient } from '@/services/api/client';
import type { BudgetItem, BudgetPeriodItem } from '@/types/budgets';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    patch: vi.fn(),
    delete: vi.fn(),
  },
  withIdempotencyKey: vi.fn((cfg = {}) => cfg),
  registerUnauthorizedHandler: vi.fn(),
}));

const mockedPost = vi.mocked(apiClient.post);

const baseBudget: BudgetItem = {
  id: 1,
  name: 'ZBB Plan',
  methodology: 'zero_based',
  cadence: 'monthly',
  cycle_start_day: 1,
  currency_code: 'USD',
  default_rollover_mode: 'reset',
  percentage_rules: null,
  is_active: true,
  is_default: true,
  created_at: null,
  updated_at: null,
};

const activePeriod: BudgetPeriodItem = {
  id: 10,
  budget_id: 1,
  period_label: 'December 2026',
  start_date: '2026-12-01',
  end_date: '2026-12-31',
  status: 'active',
  expected_income_amount: '3000.0000',
  closed_at: null,
  allocations: [
    {
      id: 101,
      budget_period_id: 10,
      category_id: 5,
      allocation_group: 'needs',
      label: null,
      planned_amount: '2000.0000',
      rollover_in_amount: '0.0000',
      rollover_mode_override: null,
      alert_threshold_percent: 80,
    },
  ],
};

describe('BudgetAllocationWorksheetTab & UnallocatedFundsBanner (FIN-P12-S09)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
    mockedPost.mockResolvedValue({
      data: {
        success: true,
        data: {
          period: activePeriod,
          strategy: {
            period_id: 10,
            methodology: 'zero_based',
            expected_income: '3000.0000',
            total_planned: '3000.0000',
            unassigned_amount: '0.0000',
            zbb_status: 'balanced',
            percentage_rules: null,
            group_breakdown: {},
          },
        },
      },
    });
  });

  it('shows ZBB under-allocated status, enforces 100% percentage rule, and triggers ZBB sweep', async () => {
    const wrapper = mount(BudgetAllocationWorksheetTab, {
      props: { budget: baseBudget, period: activePeriod },
    });

    expect(wrapper.text()).toContain('Under-Allocated');
    expect(wrapper.text()).toContain('Total Split: 100.00% (Valid)');

    // Break percentage sum -> Apply button disables
    const needsInput = wrapper.find('#pct-needs');
    await needsInput.setValue('60');
    expect(wrapper.text()).toContain('Must equal 100.00%');

    const sweepBtn = wrapper.findAll('button').find((b) => b.text().includes('Sweep Remainder'));
    expect(sweepBtn).toBeDefined();
    await sweepBtn!.trigger('click');
    await flushPromises();

    expect(mockedPost).toHaveBeenCalledWith(
      '/budget-periods/10/auto-assign-zbb-remainder',
      expect.objectContaining({ allocation_group: 'savings' }),
    );
  });

  it('locks worksheet in read-only mode when period is closed', () => {
    const closedPeriod: BudgetPeriodItem = { ...activePeriod, status: 'closed' };
    const wrapper = mount(BudgetAllocationWorksheetTab, {
      props: { budget: baseBudget, period: closedPeriod },
    });

    expect(wrapper.text()).toContain('locked for historical integrity');
    const saveBtn = wrapper.findAll('button').find((b) => b.text().includes('Save Allocations'));
    expect(saveBtn?.attributes('disabled')).toBeDefined();
  });

  it('renders UnallocatedFundsBanner with over-allocated warning state', () => {
    const wrapper = mount(UnallocatedFundsBanner, {
      props: {
        data: {
          currency_code: 'USD',
          budgetable_liquid_cash: '1000.0000',
          total_envelopes_funded: '1200.0000',
          total_earmarked_goals: '0.0000',
          unallocated_funds: '-200.0000',
          is_over_allocated: true,
        },
      },
    });

    expect(wrapper.text()).toContain('Unallocated Liquid Funds');
    expect(wrapper.text()).toContain('Over-Allocated');
  });
});
