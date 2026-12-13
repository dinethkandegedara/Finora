<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinCheckbox,
  FinConfirmDialog,
  FinDataTable,
  FinErrorBanner,
  FinInput,
  FinModal,
  FinSelect,
  FinSkeleton,
  FinTabs,
  FinTextarea,
  type DataTableColumn,
  type SelectOption,
  type TabItem,
} from '@/components/ui';
import AppShell from '@/layouts/AppShell.vue';
import { apiClient } from '@/services/api/client';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { useUiStore } from '@/stores/ui';
import {
  FinoraApiError,
  type ApiPaginationMeta,
  type ApiSuccessResponse,
  type ValidationErrors,
} from '@/types/api';
import type {
  AuditLogItem,
  AuthUser,
  CountryReference,
  CurrencyReference,
  FinancialProfileData,
  TimezoneReference,
  UserSessionItem,
  UserSettingData,
} from '@/types/identity';
import { THEME_IDS, type ExperienceMode, type ThemeId } from '@/types/money';

const TABS: TabItem[] = [
  { id: 'profile', label: 'Profile', icon: 'zmdi zmdi-account' },
  { id: 'financial', label: 'Financial', icon: 'zmdi zmdi-balance-wallet' },
  { id: 'appearance', label: 'Appearance', icon: 'zmdi zmdi-palette' },
  { id: 'security', label: 'Security & Sessions', icon: 'zmdi zmdi-shield-security' },
  { id: 'audit', label: 'Audit Log', icon: 'zmdi zmdi-time-restore' },
];

const AUDIT_COLUMNS: DataTableColumn[] = [
  { key: 'created_at', label: 'Timestamp (UTC)' },
  { key: 'event_type', label: 'Event' },
  { key: 'ip_address', label: 'IP Address', hideOnMobile: true },
  { key: 'request_id', label: 'Request ID', hideOnMobile: true },
];

const authStore = useAuthStore();
const uiStore = useUiStore();
const toastStore = useToastStore();

const activeTab = ref<string>('profile');
const loadingRefs = ref<boolean>(true);
const pageError = ref<string | null>(null);

const currencies = ref<CurrencyReference[]>([]);
const countries = ref<CountryReference[]>([]);
const timezones = ref<TimezoneReference[]>([]);

// Tab 1: Personal Profile
const name = ref<string>(authStore.user?.name ?? '');
const displayName = ref<string>(authStore.user?.profile?.display_name ?? '');
const phone = ref<string>(authStore.user?.profile?.phone ?? '');
const countryCode = ref<string>(authStore.user?.profile?.country_code ?? '');
const bio = ref<string>(authStore.user?.profile?.bio ?? '');
const savingProfile = ref<boolean>(false);
const profileErrors = ref<ValidationErrors>({});
const resendingVerify = ref<boolean>(false);

// Tab 2: Financial Profile
const originalCurrency = ref<string>(authStore.user?.financial_profile?.base_currency_code ?? 'USD');
const baseCurrencyCode = ref<string>(originalCurrency.value);
const fyMonth = ref<number>(authStore.user?.financial_profile?.financial_year_start_month ?? 1);
const fyDay = ref<number>(authStore.user?.financial_profile?.financial_year_start_day ?? 1);
const experienceMode = ref<ExperienceMode>(authStore.experienceMode);
const savingFinancial = ref<boolean>(false);
const financialErrors = ref<ValidationErrors>({});
const currencyConfirmOpen = ref<boolean>(false);

// Tab 3: Appearance & Settings
const themePreference = ref<ThemeId>(
  (authStore.user?.settings?.theme_preference as ThemeId | undefined) ?? uiStore.theme,
);
const timezone = ref<string>(authStore.user?.settings?.timezone ?? 'UTC');
const locale = ref<string>(authStore.user?.settings?.locale ?? 'en');
const dateFormat = ref<string>(authStore.user?.settings?.date_format ?? 'Y-m-d');
const privacyBlurDefault = ref<boolean>(authStore.user?.settings?.privacy_blur_default ?? false);
const aiInsightsEnabled = ref<boolean>(authStore.user?.settings?.ai_insights_enabled ?? false);
const savingSettings = ref<boolean>(false);
const settingsErrors = ref<ValidationErrors>({});

// Tab 4: Security & Sessions
const currentPassword = ref<string>('');
const newPassword = ref<string>('');
const newPasswordConfirmation = ref<string>('');
const revokeOtherOnPassChange = ref<boolean>(true);
const savingPassword = ref<boolean>(false);
const passwordErrors = ref<ValidationErrors>({});

const sessions = ref<UserSessionItem[]>([]);
const loadingSessions = ref<boolean>(false);
const revokingSessionId = ref<number | null>(null);
const revokeOthersModalOpen = ref<boolean>(false);
const revokeOthersPassword = ref<string>('');
const revokingOthers = ref<boolean>(false);
const revokeOthersError = ref<string | null>(null);

// Tab 5: Audit Logs
const auditLogs = ref<AuditLogItem[]>([]);
const loadingAudit = ref<boolean>(false);
const auditPagination = ref<ApiPaginationMeta | null>(null);

const themeChoices: ThemeId[] = THEME_IDS.filter((id): id is ThemeId => id !== 'custom');

const countryOptions = computed<SelectOption[]>(() =>
  countries.value.map((c) => ({ value: c.code, label: `${c.name} (${c.code})` })),
);
const currencyOptions = computed<SelectOption[]>(() =>
  currencies.value.map((c) => ({ value: c.code, label: `${c.code} — ${c.name} (${c.symbol})` })),
);
const timezoneOptions = computed<SelectOption[]>(() =>
  timezones.value.map((t) => ({ value: t.identifier, label: `${t.identifier} (${t.utc_offset})` })),
);
const experienceOptions: SelectOption[] = [
  { value: 'essential', label: 'Essential (Beginner)' },
  { value: 'balanced', label: 'Balanced (Intermediate)' },
  { value: 'advanced', label: 'Advanced (Analyst)' },
];
const dateFormatOptions: SelectOption[] = [
  { value: 'Y-m-d', label: 'YYYY-MM-DD (ISO)' },
  { value: 'd/m/Y', label: 'DD/MM/YYYY' },
  { value: 'm/d/Y', label: 'MM/DD/YYYY' },
  { value: 'd M Y', label: 'DD Mon YYYY' },
];
const monthOptions: SelectOption[] = Array.from({ length: 12 }, (_, idx) => ({
  value: idx + 1,
  label: `Month ${idx + 1}`,
}));
const dayOptions: SelectOption[] = Array.from({ length: 28 }, (_, idx) => ({
  value: idx + 1,
  label: `Day ${idx + 1}`,
}));

const auditTableRows = computed<Record<string, unknown>[]>(() =>
  auditLogs.value.map((row) => ({
    id: row.id,
    created_at: row.created_at,
    event_type: row.event_type,
    ip_address: row.ip_address ?? '—',
    request_id: row.request_id ?? '—',
  })),
);

async function loadInitialData(): Promise<void> {
  loadingRefs.value = true;
  pageError.value = null;

  try {
    const [curRes, cntRes, tzRes] = await Promise.all([
      apiClient.get<ApiSuccessResponse<CurrencyReference[]>>('/reference/currencies'),
      apiClient.get<ApiSuccessResponse<CountryReference[]>>('/reference/countries'),
      apiClient.get<ApiSuccessResponse<TimezoneReference[]>>('/reference/timezones'),
    ]);
    currencies.value = curRes.data.data;
    countries.value = cntRes.data.data;
    timezones.value = tzRes.data.data;
  } catch (err: unknown) {
    pageError.value = err instanceof FinoraApiError ? err.message : 'Unable to load settings data.';
  } finally {
    loadingRefs.value = false;
  }

  void loadSessions();
  void loadAuditLogs(1);
}

async function loadSessions(): Promise<void> {
  loadingSessions.value = true;
  try {
    const res = await apiClient.get<ApiSuccessResponse<UserSessionItem[]>>('/auth/sessions');
    sessions.value = res.data.data;
  } catch {
    // Non-fatal; user can switch tab and retry
  } finally {
    loadingSessions.value = false;
  }
}

async function loadAuditLogs(page = 1): Promise<void> {
  loadingAudit.value = true;
  try {
    const res = await apiClient.get<{
      success: true;
      data: AuditLogItem[];
      meta: { current_page: number; per_page: number; total: number; last_page: number };
    }>('/audit-logs', { params: { page, per_page: 15 } });

    auditLogs.value = res.data.data;
    const m = res.data.meta;
    auditPagination.value = {
      current_page: m.current_page,
      per_page: m.per_page,
      total: m.total,
      last_page: m.last_page,
      from: m.total === 0 ? 0 : (m.current_page - 1) * m.per_page + 1,
      to: Math.min(m.total, m.current_page * m.per_page),
    };
  } catch {
    auditLogs.value = [];
  } finally {
    loadingAudit.value = false;
  }
}

async function saveProfile(): Promise<void> {
  savingProfile.value = true;
  profileErrors.value = {};
  try {
    const res = await apiClient.patch<ApiSuccessResponse<{ user: AuthUser }>>('/profile', {
      name: name.value,
      display_name: displayName.value || null,
      phone: phone.value || null,
      country_code: countryCode.value || null,
      bio: bio.value || null,
    });
    authStore.setUser(res.data.data.user);
    toastStore.success('Personal profile updated.');
  } catch (err: unknown) {
    if (err instanceof FinoraApiError) {
      profileErrors.value = err.validationErrors;
      if (Object.keys(err.validationErrors).length === 0) toastStore.error(err.message);
    }
  } finally {
    savingProfile.value = false;
  }
}

async function resendVerificationEmail(): Promise<void> {
  resendingVerify.value = true;
  try {
    await apiClient.post('/auth/email/verification-notification');
    toastStore.success('Verification email sent. Please check your inbox.');
  } catch (err: unknown) {
    toastStore.error(err instanceof FinoraApiError ? err.message : 'Unable to send verification email.');
  } finally {
    resendingVerify.value = false;
  }
}

function requestSaveFinancial(): void {
  if (baseCurrencyCode.value !== originalCurrency.value) {
    currencyConfirmOpen.value = true;
    return;
  }
  void commitSaveFinancial(false);
}

async function commitSaveFinancial(confirmedCurrencyChange: boolean): Promise<void> {
  savingFinancial.value = true;
  financialErrors.value = {};
  currencyConfirmOpen.value = false;

  try {
    const res = await apiClient.patch<ApiSuccessResponse<FinancialProfileData>>('/financial-profile', {
      base_currency_code: baseCurrencyCode.value,
      financial_year_start_month: Number(fyMonth.value),
      financial_year_start_day: Number(fyDay.value),
      experience_mode: experienceMode.value,
      confirm_base_currency_change: confirmedCurrencyChange,
    });

    originalCurrency.value = res.data.data.base_currency_code;
    if (authStore.user) {
      authStore.setUser({
        ...authStore.user,
        financial_profile: res.data.data,
      });
    }
    toastStore.success('Financial preferences updated.');
  } catch (err: unknown) {
    if (err instanceof FinoraApiError) {
      financialErrors.value = err.validationErrors;
      if (Object.keys(err.validationErrors).length === 0) toastStore.error(err.message);
    }
  } finally {
    savingFinancial.value = false;
  }
}

async function saveSettings(): Promise<void> {
  savingSettings.value = true;
  settingsErrors.value = {};
  try {
    const res = await apiClient.patch<ApiSuccessResponse<UserSettingData>>('/settings', {
      theme_preference: themePreference.value,
      timezone: timezone.value,
      locale: locale.value,
      date_format: dateFormat.value,
      privacy_blur_default: privacyBlurDefault.value,
      ai_insights_enabled: aiInsightsEnabled.value,
    });

    uiStore.setTheme(res.data.data.theme_preference);
    uiStore.setPrivacyBlur(res.data.data.privacy_blur_default);
    if (authStore.user) {
      authStore.setUser({
        ...authStore.user,
        settings: res.data.data,
      });
    }
    toastStore.success('Appearance and localization settings saved.');
  } catch (err: unknown) {
    if (err instanceof FinoraApiError) {
      settingsErrors.value = err.validationErrors;
      if (Object.keys(err.validationErrors).length === 0) toastStore.error(err.message);
    }
  } finally {
    savingSettings.value = false;
  }
}

async function savePassword(): Promise<void> {
  savingPassword.value = true;
  passwordErrors.value = {};
  try {
    await apiClient.put('/auth/password', {
      current_password: currentPassword.value,
      password: newPassword.value,
      password_confirmation: newPasswordConfirmation.value,
      revoke_other_sessions: revokeOtherOnPassChange.value,
    });
    currentPassword.value = '';
    newPassword.value = '';
    newPasswordConfirmation.value = '';
    toastStore.success('Password updated successfully.');
    void loadSessions();
  } catch (err: unknown) {
    if (err instanceof FinoraApiError) {
      passwordErrors.value = err.validationErrors;
      if (Object.keys(err.validationErrors).length === 0) toastStore.error(err.message);
    }
  } finally {
    savingPassword.value = false;
  }
}

async function revokeSingleSession(sessionId: number): Promise<void> {
  revokingSessionId.value = sessionId;
  try {
    await apiClient.delete(`/auth/sessions/${sessionId}`);
    sessions.value = sessions.value.filter((s) => s.id !== sessionId);
    toastStore.success('Session revoked.');
  } catch (err: unknown) {
    toastStore.error(err instanceof FinoraApiError ? err.message : 'Unable to revoke session.');
  } finally {
    revokingSessionId.value = null;
  }
}

async function confirmRevokeOtherSessions(): Promise<void> {
  revokingOthers.value = true;
  revokeOthersError.value = null;
  try {
    await apiClient.delete('/auth/sessions/others', {
      data: { current_password: revokeOthersPassword.value },
    });
    revokeOthersModalOpen.value = false;
    revokeOthersPassword.value = '';
    toastStore.success('All other sessions have been revoked.');
    await loadSessions();
  } catch (err: unknown) {
    revokeOthersError.value =
      err instanceof FinoraApiError ? err.message : 'Unable to revoke other sessions.';
  } finally {
    revokingOthers.value = false;
  }
}

onMounted(() => {
  void loadInitialData();
});
</script>

<template>
  <AppShell page-title="Profile & Settings">
    <div class="space-y-5">
      <FinErrorBanner
        v-if="pageError"
        :message="pageError"
        @retry="loadInitialData"
      />

      <div class="grid gap-5 lg:grid-cols-12">
        <!-- Left Summary Card (Dashtreme profile.html col-lg-4 parity) -->
        <div class="lg:col-span-4">
          <FinCard>
            <div class="flex flex-col items-center text-center">
              <div class="flex h-20 w-20 items-center justify-center rounded-full border-2 border-[var(--fin-border-strong)] bg-sky-600/80 text-2xl font-bold text-white">
                {{ (authStore.user?.name ?? 'F').charAt(0).toUpperCase() }}
              </div>
              <h2 class="mt-3 text-lg font-semibold text-[var(--fin-text-primary)]">
                {{ authStore.user?.name ?? 'Finora User' }}
              </h2>
              <p class="text-xs text-[var(--fin-text-muted)]">
                {{ authStore.user?.email ?? '' }}
              </p>

              <div class="mt-3 flex flex-wrap justify-center gap-2">
                <FinBadge
                  :label="authStore.user?.email_verified_at ? 'Email Verified' : 'Unverified Email'"
                  :tone="authStore.user?.email_verified_at ? 'income' : 'warning'"
                />
                <FinBadge
                  :label="originalCurrency"
                  tone="transfer"
                />
                <FinBadge
                  :label="experienceMode"
                  tone="neutral"
                />
              </div>

              <div
                v-if="!authStore.user?.email_verified_at"
                class="mt-4 w-full"
              >
                <FinButton
                  variant="secondary"
                  size="sm"
                  block
                  :loading="resendingVerify"
                  @click="resendVerificationEmail"
                >
                  Resend Verification Email
                </FinButton>
              </div>
            </div>
          </FinCard>
        </div>

        <!-- Right Tabbed Card (Dashtreme profile.html col-lg-8 parity) -->
        <div class="lg:col-span-8">
          <FinCard no-padding>
            <div class="px-4 pt-2">
              <FinTabs
                v-model="activeTab"
                :items="TABS"
                aria-label="Profile and settings sections"
              />
            </div>

            <div class="p-5">
              <FinSkeleton
                v-if="loadingRefs"
                variant="text-line"
                :count="5"
              />

              <!-- Tab 1: Personal Profile -->
              <form
                v-else-if="activeTab === 'profile'"
                class="space-y-4"
                @submit.prevent="saveProfile"
              >
                <div class="grid gap-4 sm:grid-cols-2">
                  <FinInput
                    v-model="name"
                    label="Full Name"
                    required
                    :error="profileErrors.name?.[0]"
                  />
                  <FinInput
                    v-model="displayName"
                    label="Display Name"
                    :error="profileErrors.display_name?.[0]"
                  />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                  <FinInput
                    v-model="phone"
                    label="Phone"
                    :error="profileErrors.phone?.[0]"
                  />
                  <FinSelect
                    v-model="countryCode"
                    label="Country"
                    placeholder="Select country"
                    :options="countryOptions"
                    :error="profileErrors.country_code?.[0]"
                  />
                </div>
                <FinTextarea
                  v-model="bio"
                  label="Bio"
                  :rows="3"
                  :error="profileErrors.bio?.[0]"
                />
                <div class="flex justify-end">
                  <FinButton
                    type="submit"
                    variant="primary"
                    :loading="savingProfile"
                  >
                    Save Profile
                  </FinButton>
                </div>
              </form>

              <!-- Tab 2: Financial Profile -->
              <form
                v-else-if="activeTab === 'financial'"
                class="space-y-4"
                @submit.prevent="requestSaveFinancial"
              >
                <FinSelect
                  v-model="baseCurrencyCode"
                  label="Base Currency (ISO-4217)"
                  :options="currencyOptions"
                  required
                  :error="financialErrors.base_currency_code?.[0]"
                />
                <div class="grid gap-4 sm:grid-cols-2">
                  <FinSelect
                    :model-value="fyMonth"
                    label="Financial Year Start Month"
                    :options="monthOptions"
                    @update:model-value="fyMonth = Number($event)"
                  />
                  <FinSelect
                    :model-value="fyDay"
                    label="Financial Year Start Day (1–28)"
                    :options="dayOptions"
                    @update:model-value="fyDay = Number($event)"
                  />
                </div>
                <FinSelect
                  :model-value="experienceMode"
                  label="Progressive Disclosure Experience Tier"
                  :options="experienceOptions"
                  hint="Switching tiers never deletes or modifies your financial data."
                  @update:model-value="experienceMode = $event as ExperienceMode"
                />
                <div class="flex justify-end">
                  <FinButton
                    type="submit"
                    variant="primary"
                    :loading="savingFinancial"
                  >
                    Save Financial Preferences
                  </FinButton>
                </div>
              </form>

              <!-- Tab 3: Appearance & Preferences -->
              <form
                v-else-if="activeTab === 'appearance'"
                class="space-y-5"
                @submit.prevent="saveSettings"
              >
                <div>
                  <p class="mb-2 text-xs font-medium uppercase tracking-wider text-[var(--fin-text-secondary)]">
                    Theme Preference
                  </p>
                  <div class="grid grid-cols-4 gap-2 sm:grid-cols-8">
                    <button
                      v-for="id in themeChoices"
                      :key="id"
                      type="button"
                      :aria-label="`Select ${id}`"
                      :aria-pressed="themePreference === id"
                      class="h-9 rounded border-2"
                      :class="[
                        `bg-${id}`,
                        themePreference === id
                          ? 'border-sky-400 ring-2 ring-sky-400/50'
                          : 'border-[var(--fin-border-strong)]',
                      ]"
                      @click="
                        themePreference = id;
                        uiStore.setTheme(id);
                      "
                    />
                  </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                  <FinSelect
                    v-model="timezone"
                    label="Timezone"
                    :options="timezoneOptions"
                    :error="settingsErrors.timezone?.[0]"
                  />
                  <FinInput
                    v-model="locale"
                    label="Locale"
                    :error="settingsErrors.locale?.[0]"
                  />
                  <FinSelect
                    v-model="dateFormat"
                    label="Date Format"
                    :options="dateFormatOptions"
                    :error="settingsErrors.date_format?.[0]"
                  />
                </div>

                <FinCheckbox
                  v-model="privacyBlurDefault"
                  label="Enable Privacy Blur by default"
                  variant="primary"
                />

                <FinCheckbox
                  v-model="aiInsightsEnabled"
                  label="Enable AI Financial Assistant (Opt-In)"
                  description="AI never calculates authoritative ledger balances and remains strictly read-only."
                  variant="success"
                />

                <div class="flex justify-end">
                  <FinButton
                    type="submit"
                    variant="primary"
                    :loading="savingSettings"
                  >
                    Save Appearance &amp; Settings
                  </FinButton>
                </div>
              </form>

              <!-- Tab 4: Security & Active Sessions -->
              <div
                v-else-if="activeTab === 'security'"
                class="space-y-6"
              >
                <form
                  class="space-y-4 border-b border-[var(--fin-border-subtle)] pb-6"
                  @submit.prevent="savePassword"
                >
                  <h3 class="text-sm font-semibold text-[var(--fin-text-primary)]">
                    Change Password
                  </h3>
                  <FinInput
                    v-model="currentPassword"
                    label="Current Password"
                    type="password"
                    autocomplete="current-password"
                    required
                    :error="passwordErrors.current_password?.[0]"
                  />
                  <div class="grid gap-4 sm:grid-cols-2">
                    <FinInput
                      v-model="newPassword"
                      label="New Password"
                      type="password"
                      autocomplete="new-password"
                      required
                      :error="passwordErrors.password?.[0]"
                    />
                    <FinInput
                      v-model="newPasswordConfirmation"
                      label="Confirm New Password"
                      type="password"
                      autocomplete="new-password"
                      required
                    />
                  </div>
                  <FinCheckbox
                    v-model="revokeOtherOnPassChange"
                    label="Revoke all other active sessions after changing password"
                    variant="primary"
                  />
                  <div class="flex justify-end">
                    <FinButton
                      type="submit"
                      variant="primary"
                      :loading="savingPassword"
                    >
                      Update Password
                    </FinButton>
                  </div>
                </form>

                <div class="space-y-3">
                  <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold text-[var(--fin-text-primary)]">
                      Active Devices &amp; Sessions
                    </h3>
                    <FinButton
                      variant="danger"
                      size="sm"
                      @click="revokeOthersModalOpen = true"
                    >
                      Revoke All Other Sessions
                    </FinButton>
                  </div>

                  <FinSkeleton
                    v-if="loadingSessions"
                    variant="table-row"
                    :count="3"
                    :columns="3"
                  />

                  <ul
                    v-else
                    class="divide-y divide-[var(--fin-border-subtle)] rounded-md border border-[var(--fin-border-subtle)]"
                  >
                    <li
                      v-for="session in sessions"
                      :key="session.id"
                      class="flex flex-wrap items-center justify-between gap-3 p-3.5"
                    >
                      <div class="min-w-0">
                        <div class="flex items-center gap-2">
                          <span class="text-sm font-medium text-[var(--fin-text-primary)]">
                            {{ session.device_label }}
                          </span>
                          <FinBadge
                            v-if="session.is_current"
                            label="Current"
                            tone="income"
                          />
                        </div>
                        <p class="fin-tabular mt-0.5 text-xs text-[var(--fin-text-muted)]">
                          IP: {{ session.ip_address ?? 'Unknown' }} · Last active: {{ session.last_active_at }}
                        </p>
                      </div>
                      <FinButton
                        v-if="!session.is_current"
                        variant="secondary"
                        size="sm"
                        :loading="revokingSessionId === session.id"
                        @click="revokeSingleSession(session.id)"
                      >
                        Revoke
                      </FinButton>
                    </li>
                  </ul>
                </div>
              </div>

              <!-- Tab 5: Activity Audit Log -->
              <div v-else>
                <FinDataTable
                  :columns="AUDIT_COLUMNS"
                  :rows="auditTableRows"
                  :loading="loadingAudit"
                  :pagination="auditPagination"
                  empty-title="No security activity yet"
                  empty-description="Authentication and financial configuration events will appear here."
                  @update:page="loadAuditLogs"
                />
              </div>
            </div>
          </FinCard>
        </div>
      </div>
    </div>

    <!-- Base Currency Change Confirmation -->
    <FinConfirmDialog
      :open="currencyConfirmOpen"
      tier="standard"
      title="Confirm Base Currency Change"
      :impact-summary="`Changing your base currency from ${originalCurrency} to ${baseCurrencyCode} updates future reporting aggregation. Historical transactions retain their original native currencies and exchange-rate snapshots.`"
      confirm-label="Change Base Currency"
      :loading="savingFinancial"
      @confirm="commitSaveFinancial(true)"
      @cancel="currencyConfirmOpen = false"
    />

    <!-- Revoke All Other Sessions Modal (requires current_password) -->
    <FinModal
      :open="revokeOthersModalOpen"
      title="Revoke All Other Sessions"
      subtitle="Enter your current password to sign out every other active device."
      size="sm"
      @close="revokeOthersModalOpen = false"
    >
      <div class="space-y-4">
        <FinErrorBanner
          v-if="revokeOthersError"
          :message="revokeOthersError"
          :retryable="false"
        />
        <FinInput
          v-model="revokeOthersPassword"
          label="Current Password"
          type="password"
          autocomplete="current-password"
          required
        />
      </div>
      <template #footer>
        <FinButton
          variant="secondary"
          :disabled="revokingOthers"
          @click="revokeOthersModalOpen = false"
        >
          Cancel
        </FinButton>
        <FinButton
          variant="danger"
          :loading="revokingOthers"
          :disabled="!revokeOthersPassword"
          @click="confirmRevokeOtherSessions"
        >
          Revoke Other Sessions
        </FinButton>
      </template>
    </FinModal>
  </AppShell>
</template>
