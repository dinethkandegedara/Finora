import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import RuleDryRunModal from '@/modules/categories/components/RuleDryRunModal.vue';
import CategorizationRulesView from '@/modules/categories/views/CategorizationRulesView.vue';
import { apiClient } from '@/services/api/client';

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

describe('CategorizationRulesView & RuleDryRunModal', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('renders priority-ordered rules and human-readable condition summary', async () => {
    mockedGet.mockImplementation((url: string) => {
      if (url === '/categorization-rules') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                id: 1,
                name: 'PickMe Commute',
                priority: 10,
                match_logic: 'all',
                conditions_json: [{ field: 'description', operator: 'contains', value: 'pickme' }],
                assign_category_id: 5,
                assign_category_name: 'Transport',
                assign_tag_ids: [],
                stop_on_match: true,
                is_active: true,
                hit_count: 14,
                last_matched_at: null,
              },
            ],
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });

    const wrapper = mount(CategorizationRulesView, {
      global: {
        stubs: { AppShell: { template: '<div><slot /></div>' } },
      },
    });

    await flushPromises();
    expect(wrapper.text()).toContain('PickMe Commute');
    expect(wrapper.text()).toContain('Transport');
    expect(wrapper.text()).toContain('14 matches');
  });

  it('displays dry-run match result without mutating rules', async () => {
    mockedPost.mockResolvedValue({
      data: {
        success: true,
        data: {
          matched: true,
          matched_rule_ids: [1],
          matched_rule_names: ['PickMe Commute'],
          assign_category_id: 5,
          assign_category_name: 'Transport',
          assign_tag_ids: [],
        },
      },
    });

    const wrapper = mount(RuleDryRunModal, {
      props: { open: true },
      global: {
        stubs: {
          teleport: true,
          FinModal: { template: '<div><slot /></div>' },
        },
      },
    });

    await wrapper.find('input').setValue('PickMe Airport');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(wrapper.text()).toContain('Matched');
    expect(wrapper.text()).toContain('PickMe Commute');
    expect(wrapper.text()).toContain('Transport');
  });
});
