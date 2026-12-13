import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import LoginView from '@/modules/identity/views/LoginView.vue';
import RegisterView from '@/modules/identity/views/RegisterView.vue';
import { apiClient, ensureCsrfCookie } from '@/services/api/client';
import { useAuthStore } from '@/stores/auth';
import { useUiStore } from '@/stores/ui';
import { FinoraApiError } from '@/types/api';
import { sanitizeRedirectPath } from '@/utils/redirect';

vi.mock('@/services/api/client', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/services/api/client')>();
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      get: vi.fn(),
      post: vi.fn(),
    },
    ensureCsrfCookie: vi.fn(),
  };
});

function createTestRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: { template: '<div>Home</div>' } },
      { path: '/login', name: 'login', component: LoginView },
      { path: '/register', name: 'register', component: RegisterView },
      { path: '/forgot-password', name: 'forgot-password', component: { template: '<div />' } },
      { path: '/onboarding', name: 'onboarding', component: { template: '<div>Onboarding</div>' } },
      { path: '/accounts', name: 'accounts', component: { template: '<div>Accounts</div>' } },
    ],
  });
}

describe('Finora Auth Views, Store & Redirect Sanitization (FIN-P05-S09)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    window.localStorage.clear();
    vi.clearAllMocks();
  });

  it('sanitizes redirect query parameters to prevent open-redirect attacks', () => {
    expect(sanitizeRedirectPath('/accounts')).toBe('/accounts');
    expect(sanitizeRedirectPath('https://evil.com/phish')).toBe('/');
    expect(sanitizeRedirectPath('//evil.com')).toBe('/');
    expect(sanitizeRedirectPath('/login')).toBe('/');
    expect(sanitizeRedirectPath(undefined)).toBe('/');
  });

  it('LoginView calls ensureCsrfCookie, submits credentials, syncs theme and redirects safely', async () => {
    const router = createTestRouter();
    await router.push('/login?redirect=/accounts');
    await router.isReady();

    vi.mocked(ensureCsrfCookie).mockResolvedValueOnce(undefined);
    vi.mocked(apiClient.post).mockResolvedValueOnce({
      data: {
        success: true,
        data: {
          user: {
            public_id: 'usr-1',
            name: 'Dineth',
            email: 'dineth@example.com',
            email_verified_at: null,
            status: 'active',
            last_login_at: null,
            created_at: null,
            profile: null,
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
              theme_preference: 'theme7',
              privacy_blur_default: true,
              ai_insights_enabled: false,
            },
            onboarding_progress: {
              current_step: 'ready',
              completed_steps: ['welcome_profile', 'ready'],
              is_completed: true,
              completed_at: '2026-12-14T00:00:00Z',
            },
          },
        },
        meta: { request_id: 'req-1' },
      },
    });

    const wrapper = mount(LoginView, { global: { plugins: [router] } });
    const inputs = wrapper.findAll('input');
    await inputs[0]!.setValue('dineth@example.com');
    await inputs[1]!.setValue('Finora#2026!');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(ensureCsrfCookie).toHaveBeenCalledTimes(1);
    expect(useAuthStore().isAuthenticated).toBe(true);
    expect(useUiStore().theme).toBe('theme7');
    expect(router.currentRoute.value.fullPath).toBe('/accounts');
  });

  it('RegisterView renders inline 422 field validation errors', async () => {
    const router = createTestRouter();
    await router.push('/register');
    await router.isReady();

    vi.mocked(ensureCsrfCookie).mockResolvedValueOnce(undefined);
    vi.mocked(apiClient.post).mockRejectedValueOnce(
      new FinoraApiError({
        message: 'Validation failed.',
        httpStatus: 422,
        code: 'VALIDATION_FAILED',
        validationErrors: {
          email: ['The email has already been taken.'],
          password: ['The password field must be at least 10 characters.'],
        },
      }),
    );

    const wrapper = mount(RegisterView, { global: { plugins: [router] } });
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(wrapper.text()).toContain('The email has already been taken.');
    expect(wrapper.text()).toContain('The password field must be at least 10 characters.');
  });

  it('useAuthStore clears session state cleanly on logout', async () => {
    const authStore = useAuthStore();
    authStore.setUser({
      public_id: 'usr-2',
      name: 'Test',
      email: 'test@example.com',
      email_verified_at: null,
      status: 'active',
      last_login_at: null,
      created_at: null,
      profile: null,
      financial_profile: null,
      settings: null,
      onboarding_progress: null,
    });

    vi.mocked(apiClient.post).mockResolvedValueOnce({ data: { success: true } });

    await authStore.logout();
    expect(authStore.isAuthenticated).toBe(false);
    expect(authStore.user).toBeNull();
  });
});
