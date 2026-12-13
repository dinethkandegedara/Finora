import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import FinCategorySelect from '@/components/ui/FinCategorySelect.vue';
import FinTagInput from '@/components/ui/FinTagInput.vue';
import { apiClient } from '@/services/api/client';
import { useCategoriesStore } from '@/stores/categories';
import { useTagsStore } from '@/stores/tags';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
  },
  withIdempotencyKey: vi.fn((cfg = {}) => cfg),
  registerUnauthorizedHandler: vi.fn(),
}));

const mockedPost = vi.mocked(apiClient.post);

describe('FinCategorySelect & FinTagInput', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('excludes archived categories from picker while displaying historical archived selection', async () => {
    const store = useCategoriesStore();
    store.flatCategories = [
      {
        id: 1,
        ledger_account_id: 101,
        parent_id: null,
        domain_type: 'expense',
        name: 'Food',
        slug: 'food',
        icon_key: 'zmdi-cutlery',
        color_token: '#f97316',
        description: null,
        depth: 0,
        sort_order: 1,
        is_system: true,
        is_archived: false,
        archived_at: null,
      },
      {
        id: 2,
        ledger_account_id: 102,
        parent_id: null,
        domain_type: 'expense',
        name: 'Legacy Expense',
        slug: 'legacy-expense',
        icon_key: 'zmdi-label',
        color_token: '#64748b',
        description: null,
        depth: 0,
        sort_order: 2,
        is_system: false,
        is_archived: true,
        archived_at: '2026-12-01T00:00:00Z',
      },
    ];

    const wrapper = mount(FinCategorySelect, {
      props: { modelValue: 2, domainType: 'expense' },
    });

    expect(wrapper.text()).toContain('Legacy Expense');
    expect(wrapper.text()).toContain('(Archived)');

    await wrapper.find('button').trigger('click');
    const options = wrapper.findAll('button[role="option"]');
    expect(options).toHaveLength(1);
    expect(options[0]!.text()).toContain('Food');

    await options[0]!.trigger('click');
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual([1]);
  });

  it('supports inline quick-creating a new tag and selecting it immediately', async () => {
    const tagStore = useTagsStore();
    tagStore.tags = [
      {
        id: 10,
        name: 'Commute',
        slug: 'commute',
        tag_kind: 'tag',
        color_token: '#3b82f6',
        icon_key: null,
        is_archived: false,
        usage_count: 0,
        created_at: '2026-12-01T00:00:00Z',
      },
    ];

    mockedPost.mockResolvedValue({
      data: {
        success: true,
        data: {
          id: 11,
          name: 'Tax 2026',
          slug: 'tax-2026',
          tag_kind: 'tag',
          color_token: '#7934f3',
          icon_key: null,
          is_archived: false,
          usage_count: 0,
          created_at: '2026-12-14T00:00:00Z',
        },
      },
    });

    const wrapper = mount(FinTagInput, {
      props: { modelValue: [10] },
    });

    expect(wrapper.text()).toContain('Commute');

    await wrapper.find('input').setValue('Tax 2026');
    const createBtn = wrapper.findAll('button').find((b) => b.text().includes('+ Create "Tax 2026"'));
    expect(createBtn).toBeDefined();

    await createBtn!.trigger('click');
    await flushPromises();

    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual([[10, 11]]);
  });
});
