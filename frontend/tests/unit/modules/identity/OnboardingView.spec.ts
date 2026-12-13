import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import OnboardingView from '@/modules/identity/views/OnboardingView.vue';
import { apiClient } from '@/services/api/client';
import { useAuthStore } from '@/stores/auth';
import { useUiStore } from '@/stores/ui';

vi.mock('@/services/api/client', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/services/api/client')>();
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      get: vi.fn(),
      patch: vi.fn(),
      post: vi.fn(),
    },
  };
});

describe('OnboardingView Progressive Wizard (FIN-P05-S10)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    window.localStorage.clear();
    vi.clearAllMocks();
  });

  it('suggests currency from country, previews theme live, and completes onboarding into /', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', name: 'home', component: { template: '<div>Dashboard</div>' } },
        { path: '/onboarding', name: 'onboarding', component: OnboardingView },
      ],
    });
    await router.push('/onboarding');
    await router.isReady();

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
        return {
          data: {
            success: true,
            data: [
              {
                code: 'LK',
                name: 'Sri Lanka',
                default_currency_code: 'LKR',
                default_fy_start_month: 4,
                default_fy_start_day: 1,
                default_locale: 'en-LK',
                default_timezone: 'Asia/Colombo',
              },
            ],
            meta: { request_id: 'r2' },
          },
        };
      }
      if (url === '/reference/timezones') {
        return {
          data: {
            success: true,
            data: [{ identifier: 'Asia/Colombo', region: 'Asia', utc_offset: 'UTC+05:30' }],
            meta: { request_id: 'r3' },
          },
        };
      }
      // /auth/me re-hydration on complete
      return {
        data: {
          success: true,
          data: {
            user: {
              public_id: 'u1',
              name: 'Dineth',
              email: 'dineth@example.com',
              email_verified_at: null,
              status: 'active',
              last_login_at: null,
              created_at: null,
              profile: { display_name: 'Dineth', phone: null, country_code: 'LK', avatar_path: null, bio: null },
              financial_profile: {
                base_currency_code: 'LKR',
                financial_year_start_month: 4,
                financial_year_start_day: 1,
                experience_mode: 'balanced',
                default_rounding_mode: 'HALF_UP',
              },
              settings: {
                locale: 'en-LK',
                timezone: 'Asia/Colombo',
                date_format: 'Y-m-d',
                theme_preference: 'theme-light',
                privacy_blur_default: false,
                ai_insights_enabled: false,
              },
              onboarding_progress: {
                current_step: 'ready',
                completed_steps: ['welcome_profile', 'financial_year', 'appearance', 'ready'],
                is_completed: true,
                completed_at: '2026-12-14T00:00:00Z',
              },
            },
          },
          meta: { request_id: 'r4' },
        },
      };
    });

    vi.mocked(apiClient.patch).mockResolvedValue({
      data: { success: true, data: { current_step: 'next', completed_steps: [], is_completed: false, completed_at: null }, meta: { request_id: 'r5' } },
    });
    vi.mocked(apiClient.post).mockResolvedValue({
      data: { success: true, data: { current_step: 'ready', completed_steps: ['ready'], is_completed: true, completed_at: '2026-12-14T00:00:00Z' }, meta: { request_id: 'r6' } },
    });

    const wrapper = mount(OnboardingView, { global: { plugins: [router] } });
    await flushPromises();

    // Step 1: Select Sri Lanka -> auto-suggests LKR
    const selects = wrapper.findAll('select');
    await selects[0]!.setValue('LK');
    expect((selects[1]!.element as HTMLSelectElement).value).toBe('LKR');

    // Advance Step 1 -> Step 2
    await wrapper.findAll('button').find((b) => b.text().includes('Continue'))!.trigger('click');
    await flushPromises();

    // Step 2 -> Step 3
    await wrapper.findAll('button').find((b) => b.text().includes('Continue'))!.trigger('click');
    await flushPromises();

    // Step 3: Live theme preview
    await wrapper.get('button[aria-label="Preview theme-light"]').trigger('click');
    expect(useUiStore().theme).toBe('theme-light');

    // Step 3 -> Step 4
    await wrapper.findAll('button').find((b) => b.text().includes('Continue'))!.trigger('click');
    await flushPromises();

    // Step 4: Complete Setup
    await wrapper.findAll('button').find((b) => b.text().includes('Complete Setup'))!.trigger('click');
    await flushPromises();

    expect(apiClient.post).toHaveBeenCalledWith('/onboarding/complete');
    expect(useAuthStore().onboardingCompleted).toBe(true);
    expect(router.currentRoute.value.path).toBe('/');
  });
});
