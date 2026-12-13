import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import ProfileSettingsView from '@/modules/identity/views/ProfileSettingsView.vue';
import { apiClient } from '@/services/api/client';
import { useAuthStore } from '@/stores/auth';

vi.mock('@/services/api/client', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/services/api/client')>();
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      get: vi.fn(),
      patch: vi.fn(),
      put: vi.fn(),
      post: vi.fn(),
      delete: vi.fn(),
    },
  };
});

describe('ProfileSettingsView (FIN-P05-S11)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    window.localStorage.clear();
    vi.clearAllMocks();
  });

  it('switches tabs, guards base currency change with FinConfirmDialog, and revokes a non-current session', async () => {
    const authStore = useAuthStore();
    authStore.setUser({
      public_id: 'u-1',
      name: 'Dineth',
      email: 'dineth@example.com',
      email_verified_at: null,
      status: 'active',
      last_login_at: null,
      created_at: null,
      profile: { display_name: 'Dineth', phone: null, country_code: 'LK', avatar_path: null, bio: null },
      financial_profile: {
        base_currency_code: 'USD',
        financial_year_start_month: 1,
        financial_year_start_day: 1,
        experience_mode: 'essential',
        default_rounding_mode: 'HALF_UP',
      },
      settings: {
        locale: 'en',
        timezone: 'UTC',
        date_format: 'Y-m-d',
        theme_preference: 'theme1',
        privacy_blur_default: false,
        ai_insights_enabled: false,
      },
      onboarding_progress: {
        current_step: 'ready',
        completed_steps: ['ready'],
        is_completed: true,
        completed_at: '2026-12-14T00:00:00Z',
      },
    });

    vi.mocked(apiClient.get).mockImplementation(async (url: string) => {
      if (url === '/reference/currencies') {
        return {
          data: {
            success: true,
            data: [
              { code: 'USD', name: 'US Dollar', symbol: '$', decimal_digits: 2, symbol_position: 'prefix' },
              { code: 'LKR', name: 'Sri Lankan Rupee', symbol: 'Rs', decimal_digits: 2, symbol_position: 'prefix' },
            ],
            meta: { request_id: 'r1' },
          },
        };
      }
      if (url === '/reference/countries') {
        return { data: { success: true, data: [], meta: { request_id: 'r2' } } };
      }
      if (url === '/reference/timezones') {
        return {
          data: {
            success: true,
            data: [{ identifier: 'UTC', region: 'UTC', utc_offset: 'UTC+00:00' }],
            meta: { request_id: 'r3' },
          },
        };
      }
      if (url === '/auth/sessions') {
        return {
          data: {
            success: true,
            data: [
              { id: 1, session_type: 'web', device_label: 'Chrome on Windows', ip_address: '127.0.0.1', last_active_at: '2026-12-14T00:00:00Z', created_at: null, is_current: true },
              { id: 2, session_type: 'api_token', device_label: 'iPhone 16', ip_address: '10.0.0.2', last_active_at: '2026-12-14T00:00:00Z', created_at: null, is_current: false },
            ],
            meta: { request_id: 'r4' },
          },
        };
      }
      return {
        data: {
          success: true,
          data: [],
          meta: { current_page: 1, per_page: 15, total: 0, last_page: 1, request_id: 'r5' },
        },
      };
    });

    vi.mocked(apiClient.delete).mockResolvedValueOnce({ data: { success: true } });

    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', name: 'home', component: { template: '<div />' } },
        { path: '/settings/profile', name: 'settings.profile', component: ProfileSettingsView },
      ],
    });
    await router.push('/settings/profile');
    await router.isReady();

    const wrapper = mount(ProfileSettingsView, {
      global: { plugins: [router], stubs: { Teleport: true } },
    });
    await flushPromises();

    // Switch to Financial tab & change base currency -> opens FinConfirmDialog
    const financialTab = wrapper.findAll('[role="tab"]').find((t) => t.text().includes('Financial'));
    await financialTab!.trigger('click');
    await wrapper.findAll('select')[0]!.setValue('LKR');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(wrapper.text()).toContain('Confirm Base Currency Change');

    // Switch to Security & Sessions tab and revoke iPhone 16
    const securityTab = wrapper.findAll('[role="tab"]').find((t) => t.text().includes('Security'));
    await securityTab!.trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('iPhone 16');
    const revokeBtn = wrapper.findAll('button').find((b) => b.text().trim() === 'Revoke');
    await revokeBtn!.trigger('click');
    await flushPromises();

    expect(apiClient.delete).toHaveBeenCalledWith('/auth/sessions/2');
    expect(wrapper.text()).not.toContain('iPhone 16');
  });
});
