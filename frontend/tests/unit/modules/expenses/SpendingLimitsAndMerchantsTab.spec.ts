import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import SpendingLimitsAndMerchantsTab from '@/modules/expenses/components/SpendingLimitsAndMerchantsTab.vue';
import { apiClient } from '@/services/api/client';
import { useExpensesStore } from '@/stores/expenses';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
    patch: vi.fn(),
    delete: vi.fn(),
  },
  withIdempotencyKey: vi.fn((cfg = {}) => cfg),
  registerUnauthorizedHandler: vi.fn(),
}));

const mockedGet = vi.mocked(apiClient.get);
const mockedPost = vi.mocked(apiClient.post);

describe('SpendingLimitsAndMerchantsTab (FIN-P11-S10)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
    mockedGet.mockResolvedValue({ data: { success: true, data: [] } });

    const expStore = useExpensesStore();
    expStore.spendingLimits = [
      {
        id: 1,
        name: 'Monthly Dining Cap',
        scope_type: 'category',
        category_id: 10,
        category_name: 'Dining Out',
        merchant_id: null,
        merchant_name: null,
        period_type: 'monthly',
        period_start: '2026-12-01',
        period_end: '2026-12-31',
        currency_code: 'USD',
        limit_amount: '100.0000',
        spent_amount: '90.0000',
        remaining_amount: '10.0000',
        utilization_percent: '90.00',
        warning_threshold_percent: 80,
        status: 'warning',
        is_active: true,
      },
    ];
    expStore.merchants = [
      {
        id: 1,
        name: 'Uber *Trip 123',
        normalized_name: 'uber *trip 123',
        default_category_id: null,
        default_category_name: null,
        website_url: null,
        notes: null,
        transaction_count: 2,
        total_spend_base: '45.0000',
      },
      {
        id: 2,
        name: 'Uber',
        normalized_name: 'uber',
        default_category_id: null,
        default_category_name: null,
        website_url: null,
        notes: null,
        transaction_count: 5,
        total_spend_base: '120.0000',
      },
    ];
    expStore.topMerchants = [
      { merchant_id: 2, name: 'Uber', transaction_count: 5, total_spend_base: '120.0000' },
    ];
  });

  it('renders spending limit warning card and merges duplicate merchants via MerchantMergeModal', async () => {
    mockedPost.mockResolvedValue({ data: { success: true, data: { id: 2, name: 'Uber', merged_source_id: 1 } } });

    const wrapper = mount(SpendingLimitsAndMerchantsTab, {
      global: {
        stubs: {
          teleport: true,
          FinBarChart: { template: '<div data-testid="bar-stub" />' },
        },
      },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Monthly Dining Cap');
    expect(wrapper.text()).toContain('warning');
    expect(wrapper.text()).toContain('90.00%');

    await wrapper.find('[data-testid="merge-merchant-1"]').trigger('click');
    await flushPromises();
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(mockedPost).toHaveBeenCalledWith('/merchants/1/merge', { target_merchant_id: 2 });
  });
});
