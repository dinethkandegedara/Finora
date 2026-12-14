import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import BudgetEnvelopesTab from '@/modules/budgets/components/BudgetEnvelopesTab.vue';
import EnvelopeReallocateModal from '@/modules/budgets/components/EnvelopeReallocateModal.vue';
import PeriodRolloverWizardModal from '@/modules/budgets/components/PeriodRolloverWizardModal.vue';
import { apiClient } from '@/services/api/client';
import { useBudgetsStore } from '@/stores/budgets';
import type { BudgetEnvelopeItem, BudgetItem } from '@/types/budgets';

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

const mockedGet = vi.mocked(apiClient.get);
const mockedPost = vi.mocked(apiClient.post);

const budget: BudgetItem = {
  id: 1,
  name: 'Envelope Plan',
  methodology: 'envelope',
  cadence: 'monthly',
  cycle_start_day: 1,
  currency_code: 'USD',
  default_rollover_mode: 'carry_positive',
  percentage_rules: null,
  is_active: true,
  is_default: true,
  created_at: null,
  updated_at: null,
};

const envA: BudgetEnvelopeItem = {
  id: 11,
  budget_id: 1,
  category_id: null,
  name: 'Groceries Envelope',
  currency_code: 'USD',
  current_balance: '300.0000',
  target_amount: '500.0000',
  is_archived: false,
};

const envB: BudgetEnvelopeItem = {
  id: 12,
  budget_id: 1,
  category_id: null,
  name: 'Savings Reserve',
  currency_code: 'USD',
  current_balance: '100.0000',
  target_amount: null,
  is_archived: false,
};

describe('BudgetEnvelopesTab, ReallocateModal & PeriodRolloverWizardModal (FIN-P12-S10)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('renders envelope cards and guards against overdraft reallocation', async () => {
    const store = useBudgetsStore();
    store.envelopes = [envA, envB];

    const wrapper = mount(BudgetEnvelopesTab, {
      props: { budget },
    });
    expect(wrapper.text()).toContain('Groceries Envelope');
    expect(wrapper.text()).toContain('Savings Reserve');

    // Reallocate modal client-side insufficient balance guard
    const modal = mount(EnvelopeReallocateModal, {
      props: {
        open: true,
        envelopes: [envA, envB],
        initialFromId: 11,
        currencyCode: 'USD',
      },
    });
    await flushPromises();

    // Open prop watcher runs on change, set amount > 300
    const modalClosed = mount(EnvelopeReallocateModal, {
      props: { open: false, envelopes: [envA, envB], initialFromId: 11, currencyCode: 'USD' },
    });
    await modalClosed.setProps({ open: true });
    await flushPromises();

    const inputs = modalClosed.findAll('input');
    const amountInput = inputs[0];
    expect(amountInput).toBeDefined();
    await amountInput!.setValue('450');
    await modalClosed.find('form').trigger('submit.prevent');

    expect(modalClosed.text()).toContain('Insufficient balance');
    expect(modalClosed.emitted('submit')).toBeUndefined();
    modal.unmount();
  });

  it('loads period close preview and executes close rollover on confirmation', async () => {
    mockedGet.mockImplementation((url: string) => {
      if (url === '/budget-periods/10/preview-close') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              period_id: 10,
              period_label: 'December 2026',
              status: 'active',
              currency_code: 'USD',
              next_period_start: '2027-01-01',
              next_period_end: '2027-01-31',
              total_sweep_to_savings: '120.0000',
              total_next_rollover_in: '50.0000',
              rows: [
                {
                  allocation_id: 1,
                  category_id: 5,
                  category_name: 'Groceries',
                  allocation_group: 'needs',
                  effective_budget: '500.0000',
                  actual_spent: '450.0000',
                  closing_variance: '50.0000',
                  rollover_mode: 'carry_positive',
                  next_rollover_in: '50.0000',
                  sweep_to_savings_amount: '0.0000',
                },
              ],
            },
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });
    mockedPost.mockResolvedValue({ data: { success: true, data: {} } });

    const store = useBudgetsStore();
    store.envelopes = [envA, envB];

    const wrapper = mount(PeriodRolloverWizardModal, {
      props: { open: false, periodId: 10 },
    });
    await wrapper.setProps({ open: true });
    await flushPromises();

    expect(wrapper.text()).toContain('2027-01-01');
    expect(wrapper.text()).toContain('Groceries');

    const confirmBtn = wrapper.findAll('button').find((b) => b.text().includes('Confirm Close & Rollover'));
    expect(confirmBtn).toBeDefined();
    await confirmBtn!.trigger('click');
    await flushPromises();

    expect(mockedPost).toHaveBeenCalledWith(
      '/budget-periods/10/close',
      expect.objectContaining({ savings_envelope_id: 11 }),
    );
  });
});
