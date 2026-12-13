import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import FinColorPicker from '@/components/ui/FinColorPicker.vue';
import FinIconPicker from '@/components/ui/FinIconPicker.vue';
import TagsManagerView from '@/modules/categories/views/TagsManagerView.vue';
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

describe('FinIconPicker, FinColorPicker & TagsManagerView', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('filters icons and emits allow-listed icon keys', async () => {
    const wrapper = mount(FinIconPicker, {
      props: { modelValue: 'zmdi-label' },
    });

    const search = wrapper.find('input');
    await search.setValue('gold');
    const options = wrapper.findAll('button[role="option"]');
    expect(options.length).toBeGreaterThan(0);

    await options[0]!.trigger('click');
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['zmdi-diamond']);
  });

  it('emits selected color token from FinColorPicker', async () => {
    const wrapper = mount(FinColorPicker, {
      props: { modelValue: '#14b6ff' },
    });

    const emeraldBtn = wrapper.find('button[aria-label="Emerald"]');
    await emeraldBtn.trigger('click');
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['#10b981']);
  });

  it('renders tags and labels with usage counts in TagsManagerView', async () => {
    mockedGet.mockResolvedValue({
      data: {
        success: true,
        data: [
          {
            id: 1,
            name: 'Tax-Deductible',
            slug: 'tax-deductible',
            tag_kind: 'tag',
            color_token: '#10b981',
            icon_key: 'zmdi-receipt',
            is_archived: false,
            usage_count: 5,
            created_at: '2026-12-01T00:00:00Z',
          },
        ],
      },
    });

    const wrapper = mount(TagsManagerView, {
      global: {
        stubs: {
          AppShell: { template: '<div><slot /></div>' },
        },
      },
    });

    await flushPromises();
    expect(wrapper.text()).toContain('Tax-Deductible');
    expect(wrapper.text()).toContain('5 linked');
  });
});
