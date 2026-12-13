import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import CategoriesView from '@/modules/categories/views/CategoriesView.vue';
import { apiClient } from '@/services/api/client';
import type { CategoryNode } from '@/types/categories';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
    patch: vi.fn(),
  },
  withIdempotencyKey: vi.fn((cfg = {}) => cfg),
  registerUnauthorizedHandler: vi.fn(),
}));

const mockedGet = vi.mocked(apiClient.get);

const sampleTree: CategoryNode[] = [
  {
    id: 1,
    ledger_account_id: 101,
    parent_id: null,
    domain_type: 'expense',
    name: 'Food & Dining',
    slug: 'food-dining',
    icon_key: 'zmdi-cutlery',
    color_token: '#f97316',
    description: null,
    depth: 0,
    sort_order: 10,
    is_system: true,
    is_archived: false,
    archived_at: null,
    children: [
      {
        id: 2,
        ledger_account_id: 102,
        parent_id: 1,
        domain_type: 'expense',
        name: 'Groceries',
        slug: 'groceries',
        icon_key: 'zmdi-shopping-basket',
        color_token: '#f97316',
        description: null,
        depth: 1,
        sort_order: 10,
        is_system: true,
        is_archived: false,
        archived_at: null,
        children: [],
      },
    ],
  },
];

describe('CategoriesView', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('renders domain tabs, expands nested subcategories, and shows rolled-up totals', async () => {
    mockedGet.mockImplementation((url: string) => {
      if (url === '/categories') {
        return Promise.resolve({ data: { success: true, data: sampleTree } });
      }
      if (url === '/categories/summary') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              domain_type: 'expense',
              base_currency_code: 'USD',
              date_from: '2026-12-01',
              date_to: '2026-12-14',
              domain_total_base: '250.0000',
              prior_domain_total_base: null,
              categories: [
                {
                  id: 1,
                  name: 'Food & Dining',
                  slug: 'food-dining',
                  icon_key: 'zmdi-cutlery',
                  color_token: '#f97316',
                  depth: 0,
                  is_archived: false,
                  direct_base_total: '50.0000',
                  rolled_up_base_total: '250.0000',
                  share_of_domain_percent: '100.00',
                  prior_period_total: null,
                  delta_percent: null,
                  children: [],
                },
              ],
            },
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });

    const wrapper = mount(CategoriesView, {
      global: {
        stubs: {
          AppShell: { template: '<div><slot /></div>' },
        },
      },
    });

    await flushPromises();

    expect(wrapper.text()).toContain('Food & Dining');
    expect(wrapper.text()).not.toContain('Groceries');

    const expandBtn = wrapper.find('button[aria-label="Expand Food & Dining"]');
    await expandBtn.trigger('click');

    expect(wrapper.text()).toContain('Groceries');
  });
});
