import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import MoneyLentTab from '@/modules/liabilities/components/MoneyLentTab.vue';
import { apiClient } from '@/services/api/client';
import { useLiabilitiesStore } from '@/stores/liabilities';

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

describe('MoneyLentTab (FIN-P13-S12)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
    mockedPost.mockResolvedValue({ data: { success: true, data: {} } });
  });

  it('renders counterparty cards and requires explicit confirmation before Bad Debt Write-Off', async () => {
    const store = useLiabilitiesStore();
    store.receivablesPayload = {
      summary: {
        active_count: 1,
        overdue_count: 0,
        total_lent: '30000.0000',
        total_outstanding: '7500.0000',
      },
      receivables: [
        {
          id: 4,
          counterparty_name: 'Kasun Perera',
          counterparty_contact: null,
          currency_code: 'LKR',
          principal_lent: '30000.0000',
          principal_outstanding: '7500.0000',
          interest_rate: '0.000000',
          interest_convention: 'none',
          lent_date: '2026-01-05',
          due_date: '2026-06-01',
          status: 'partial',
          notes: null,
        },
      ],
    };

    const wrapper = mount(MoneyLentTab, {
      props: { defaultCurrency: 'LKR' },
      global: { stubs: { Teleport: true } },
    });

    expect(wrapper.text()).toContain('Kasun Perera');
    expect(wrapper.text()).toContain('75%');

    const writeOffBtn = wrapper.findAll('button').find((b) => b.text().includes('Write Off Bad Debt'));
    expect(writeOffBtn).toBeDefined();
    await writeOffBtn!.trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('Write Off Uncollectible Receivable?');
    expect(wrapper.text()).toContain('Bad Debt Expense');
  });
});
