import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import SystemStatusView from '@/modules/dashboard/views/SystemStatusView.vue';
import { apiClient, ensureCsrfCookie } from '@/services/api/client';
import { FinoraApiError } from '@/types/api';

vi.mock('@/services/api/client', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/services/api/client')>();
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      get: vi.fn(),
    },
    ensureCsrfCookie: vi.fn(),
  };
});

async function mountView() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: { template: '<div />' } },
      { path: '/system-status', name: 'system-status', component: SystemStatusView },
    ],
  });
  await router.push('/system-status');
  await router.isReady();

  return mount(SystemStatusView, {
    global: {
      plugins: [router],
    },
  });
}

describe('SystemStatusView (FIN-P04-S11)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('renders live /api/v1/health response and X-Request-Id and verifies CSRF handshake', async () => {
    vi.mocked(apiClient.get).mockResolvedValueOnce({
      data: {
        success: true,
        data: {
          status: 'ok',
          checks: {
            database: 'up',
            storage: 'up',
          },
          version: '1.0.0-dev',
          timezone: 'UTC',
          timestamp_utc: '2026-12-13T18:30:00+00:00',
        },
        meta: {
          request_id: 'req-live-health-001',
        },
      },
    });
    vi.mocked(ensureCsrfCookie).mockResolvedValueOnce(undefined);

    const wrapper = await mountView();
    await flushPromises();

    expect(apiClient.get).toHaveBeenCalledWith('/health');
    expect(wrapper.text()).toContain('1.0.0-dev');
    expect(wrapper.text()).toContain('req-live-health-001');
    expect(wrapper.text()).toContain('UTC');

    const csrfBtn = wrapper
      .findAll('button')
      .find((btn) => btn.text().includes('Test Sanctum CSRF'));
    expect(csrfBtn).toBeDefined();
    await csrfBtn!.trigger('click');
    await flushPromises();

    expect(ensureCsrfCookie).toHaveBeenCalledTimes(1);
    expect(wrapper.text()).toContain('Verified (204)');
  });

  it('displays FinErrorBanner with request_id when /api/v1/health fails', async () => {
    vi.mocked(apiClient.get).mockRejectedValueOnce(
      new FinoraApiError({
        message: 'Database offline.',
        httpStatus: 503,
        code: 'SERVICE_UNAVAILABLE',
        requestId: 'req-503-xyz',
      }),
    );

    const wrapper = await mountView();
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain('Database offline.');
    expect(wrapper.get('[role="alert"]').text()).toContain('req-503-xyz');
  });
});
