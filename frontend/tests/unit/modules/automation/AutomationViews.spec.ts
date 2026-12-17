import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { apiClient } from '@/services/api/client';
import AutomationStudioView from '@/modules/automation/views/AutomationStudioView.vue';
import NotificationsCenterView from '@/modules/automation/views/NotificationsCenterView.vue';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
    patch: vi.fn(),
    delete: vi.fn(),
  },
}));

describe('Phase 21 Notifications & Automation Studio Views', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('renders NotificationsCenterView with unread alerts', async () => {
    vi.mocked(apiClient.get).mockResolvedValue({
      data: {
        data: [
          { id: 1, alert_type: 'pawn_maturity', severity: 'critical', title: 'Gold Pawn Maturing', body: 'Due in 18 days', action_url: '/liabilities', read_at: null, created_at: '2026-12-17' },
        ],
        meta: { unread_count: 1 },
      },
    });

    const wrapper = mount(NotificationsCenterView, {
      global: { stubs: { AppShell: { template: '<div><slot /></div>' } } },
    });
    await flushPromises();
    expect(wrapper.text()).toContain('Notification Center');
    expect(wrapper.text()).toContain('Gold Pawn Maturing');
  });

  it('renders AutomationStudioView with rules and subscriptions', async () => {
    vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [] } });
    const wrapper = mount(AutomationStudioView, {
      global: { stubs: { AppShell: { template: '<div><slot /></div>' } } },
    });
    await flushPromises();
    expect(wrapper.text()).toContain('Automation Rules Studio');
  });
});
