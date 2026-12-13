import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { apiClient, ensureCsrfCookie } from '@/services/api/client';
import { useToastStore } from '@/stores/toast';
import { useUiStore } from '@/stores/ui';
import { FinoraApiError, type ApiSuccessResponse } from '@/types/api';
import type { AuthUser } from '@/types/identity';
import type { ExperienceMode } from '@/types/money';

export interface LoginPayload {
  email: string;
  password: string;
  remember?: boolean;
}

export interface RegisterPayload {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
  base_currency_code?: string | null;
  country_code?: string | null;
}

export interface ResetPasswordPayload {
  token: string;
  email: string;
  password: string;
  password_confirmation: string;
}

export const useAuthStore = defineStore('auth', () => {
  const user = ref<AuthUser | null>(null);
  const isHydrated = ref<boolean>(false);

  const isAuthenticated = computed<boolean>(() => user.value !== null);
  const onboardingCompleted = computed<boolean>(
    () => user.value?.onboarding_progress?.is_completed ?? false,
  );
  const experienceMode = computed<ExperienceMode>(
    () => user.value?.financial_profile?.experience_mode ?? 'essential',
  );

  function syncUiFromUser(nextUser: AuthUser | null): void {
    if (!nextUser?.settings) {
      return;
    }

    const uiStore = useUiStore();
    if (nextUser.settings.theme_preference) {
      uiStore.setTheme(nextUser.settings.theme_preference);
    }
    if (typeof nextUser.settings.privacy_blur_default === 'boolean') {
      uiStore.setPrivacyBlur(nextUser.settings.privacy_blur_default);
    }
  }

  function setUser(nextUser: AuthUser | null): void {
    user.value = nextUser;
    syncUiFromUser(nextUser);
  }

  function clearSession(): void {
    user.value = null;
    isHydrated.value = true;
  }

  async function hydrate(force = false): Promise<void> {
    if (isHydrated.value && !force) {
      return;
    }

    try {
      const response = await apiClient.get<ApiSuccessResponse<{ user: AuthUser }>>('/auth/me');
      setUser(response.data.data.user);
    } catch (err: unknown) {
      if (err instanceof FinoraApiError && err.httpStatus === 401) {
        user.value = null;
      } else {
        user.value = null;
      }
    } finally {
      isHydrated.value = true;
    }
  }

  async function login(payload: LoginPayload): Promise<AuthUser> {
    await ensureCsrfCookie();
    const response = await apiClient.post<ApiSuccessResponse<{ user: AuthUser }>>(
      '/auth/login',
      payload,
    );
    setUser(response.data.data.user);
    isHydrated.value = true;
    return response.data.data.user;
  }

  async function register(payload: RegisterPayload): Promise<AuthUser> {
    await ensureCsrfCookie();
    const response = await apiClient.post<ApiSuccessResponse<{ user: AuthUser }>>(
      '/auth/register',
      payload,
    );
    setUser(response.data.data.user);
    isHydrated.value = true;
    return response.data.data.user;
  }

  async function logout(): Promise<void> {
    try {
      await apiClient.post('/auth/logout');
    } catch {
      // Ignore already-expired session errors during logout
    } finally {
      user.value = null;
      isHydrated.value = true;
      useToastStore().clear();
    }
  }

  async function forgotPassword(email: string): Promise<string> {
    await ensureCsrfCookie();
    const response = await apiClient.post<ApiSuccessResponse<{ message: string }>>(
      '/auth/forgot-password',
      { email },
    );
    return response.data.data.message;
  }

  async function resetPassword(payload: ResetPasswordPayload): Promise<string> {
    await ensureCsrfCookie();
    const response = await apiClient.post<ApiSuccessResponse<{ message: string }>>(
      '/auth/reset-password',
      payload,
    );
    return response.data.data.message;
  }

  return {
    user,
    isAuthenticated,
    isHydrated,
    onboardingCompleted,
    experienceMode,
    setUser,
    clearSession,
    hydrate,
    login,
    register,
    logout,
    forgotPassword,
    resetPassword,
  };
});
