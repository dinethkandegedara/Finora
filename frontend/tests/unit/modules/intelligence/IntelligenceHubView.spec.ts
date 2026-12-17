import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { apiClient } from '@/services/api/client';
import IntelligenceHubView from '@/modules/intelligence/views/IntelligenceHubView.vue';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
  },
}));

describe('IntelligenceHubView (FIN-P22-S07/S08/S09)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('renders personalized insights feed, explainers, and conversational assistant', async () => {
    vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [] } });

    const wrapper = mount(IntelligenceHubView, {
      global: { stubs: { AppShell: { template: '<div><slot /></div>' } } },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('AI Financial Assistant & Insights');
    expect(wrapper.text()).toContain('Contextual Explain-This');
    expect(wrapper.text()).toContain('Read-Only Financial Assistant');
  });
});
