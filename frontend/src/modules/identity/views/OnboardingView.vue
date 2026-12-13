<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import {
  FinBadge,
  FinBrandLogo,
  FinButton,
  FinCard,
  FinCheckbox,
  FinErrorBanner,
  FinSelect,
  FinSkeleton,
  type SelectOption,
} from '@/components/ui';
import { apiClient } from '@/services/api/client';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { useUiStore } from '@/stores/ui';
import { FinoraApiError, type ApiSuccessResponse } from '@/types/api';
import type {
  CountryReference,
  CurrencyReference,
  OnboardingProgressData,
  TimezoneReference,
} from '@/types/identity';
import { THEME_IDS, type ExperienceMode, type ThemeId } from '@/types/money';

type StepKey = 'welcome_profile' | 'financial_year' | 'appearance' | 'ready';

const STEPS: { key: StepKey; label: string }[] = [
  { key: 'welcome_profile', label: '1. Region & Currency' },
  { key: 'financial_year', label: '2. Financial Year & Tier' },
  { key: 'appearance', label: '3. Appearance' },
  { key: 'ready', label: '4. Ready' },
];

const EXPERIENCE_TIERS: {
  id: ExperienceMode;
  title: string;
  tagline: string;
  details: string;
}[] = [
  {
    id: 'essential',
    title: 'Essential',
    tagline: 'Simple daily tracking',
    details: 'Balances, quick income/expense entry, category summaries & upcoming bills.',
  },
  {
    id: 'balanced',
    title: 'Balanced',
    tagline: 'Budgets, goals & debt',
    details: 'Adds monthly/envelope budgets, savings goals, recurring calendar & loan schedules.',
  },
  {
    id: 'advanced',
    title: 'Advanced',
    tagline: 'Full financial studio',
    details: 'Unlocks gold pawn calculators, gig/vehicle cost centers, ledger inspector & what-if sandbox.',
  },
];

const router = useRouter();
const authStore = useAuthStore();
const uiStore = useUiStore();
const toastStore = useToastStore();

const loadingRefs = ref<boolean>(true);
const saving = ref<boolean>(false);
const errorMessage = ref<string | null>(null);

const currencies = ref<CurrencyReference[]>([]);
const countries = ref<CountryReference[]>([]);
const timezones = ref<TimezoneReference[]>([]);

const currentStepIndex = ref<number>(0);
const userPickedCurrency = ref<boolean>(false);

const countryCode = ref<string>(authStore.user?.profile?.country_code ?? '');
const baseCurrencyCode = ref<string>(authStore.user?.financial_profile?.base_currency_code ?? 'USD');
const timezone = ref<string>(
  authStore.user?.settings?.timezone ??
    (typeof Intl !== 'undefined' ? Intl.DateTimeFormat().resolvedOptions().timeZone : 'UTC'),
);
const fyMonth = ref<number>(authStore.user?.financial_profile?.financial_year_start_month ?? 1);
const fyDay = ref<number>(authStore.user?.financial_profile?.financial_year_start_day ?? 1);
const experienceMode = ref<ExperienceMode>(authStore.experienceMode);
const themePreference = ref<ThemeId>(uiStore.theme);
const privacyBlurDefault = ref<boolean>(authStore.user?.settings?.privacy_blur_default ?? false);

const currentStep = computed<StepKey>(() => STEPS[currentStepIndex.value]?.key ?? 'welcome_profile');

const countryOptions = computed<SelectOption[]>(() =>
  countries.value.map((c) => ({ value: c.code, label: `${c.name} (${c.code})` })),
);

const currencyOptions = computed<SelectOption[]>(() =>
  currencies.value.map((c) => ({ value: c.code, label: `${c.code} — ${c.name} (${c.symbol})` })),
);

const timezoneOptions = computed<SelectOption[]>(() =>
  timezones.value.map((t) => ({ value: t.identifier, label: `${t.identifier} (${t.utc_offset})` })),
);

const themeChoices: ThemeId[] = THEME_IDS.filter((id): id is ThemeId => id !== 'custom');

async function loadReferences(): Promise<void> {
  loadingRefs.value = true;
  errorMessage.value = null;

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
    errorMessage.value =
      err instanceof FinoraApiError ? err.message : 'Unable to load reference catalogs.';
  } finally {
    loadingRefs.value = false;
  }
}

function handleCountryChange(code: string): void {
  countryCode.value = code;
  const match = countries.value.find((c) => c.code === code);
  if (!match) {
    return;
  }

  if (!userPickedCurrency.value && match.default_currency_code) {
    baseCurrencyCode.value = match.default_currency_code;
  }
  if (match.default_timezone) {
    timezone.value = match.default_timezone;
  }
  fyMonth.value = match.default_fy_start_month;
  fyDay.value = match.default_fy_start_day;
}

function handleCurrencyChange(code: string): void {
  userPickedCurrency.value = true;
  baseCurrencyCode.value = code;
}

function applyFyPreset(month: number, day: number): void {
  fyMonth.value = month;
  fyDay.value = day;
}

function previewTheme(themeId: ThemeId): void {
  themePreference.value = themeId;
  uiStore.setTheme(themeId);
}

async function saveCurrentStepAndAdvance(): Promise<void> {
  saving.value = true;
  errorMessage.value = null;

  try {
    let payload: Record<string, unknown> = { step: currentStep.value };

    if (currentStep.value === 'welcome_profile') {
      payload = {
        step: 'welcome_profile',
        country_code: countryCode.value || null,
        base_currency_code: baseCurrencyCode.value,
        timezone: timezone.value,
      };
    } else if (currentStep.value === 'financial_year') {
      payload = {
        step: 'financial_year',
        financial_year_start_month: fyMonth.value,
        financial_year_start_day: fyDay.value,
        experience_mode: experienceMode.value,
      };
    } else if (currentStep.value === 'appearance') {
      payload = {
        step: 'appearance',
        theme_preference: themePreference.value,
        privacy_blur_default: privacyBlurDefault.value,
      };
    }

    await apiClient.patch<ApiSuccessResponse<OnboardingProgressData>>('/onboarding/step', payload);

    if (currentStepIndex.value < STEPS.length - 1) {
      currentStepIndex.value += 1;
    }
  } catch (err: unknown) {
    errorMessage.value =
      err instanceof FinoraApiError ? err.message : 'Unable to save onboarding step.';
  } finally {
    saving.value = false;
  }
}

async function finishOnboarding(skipped = false): Promise<void> {
  saving.value = true;
  errorMessage.value = null;

  try {
    const endpoint = skipped ? '/onboarding/skip' : '/onboarding/complete';
    await apiClient.post<ApiSuccessResponse<OnboardingProgressData>>(endpoint);
    await authStore.hydrate(true);
    toastStore.success('Welcome to Finora! Your workspace is ready.', 'Setup Complete');
    await router.push('/');
  } catch (err: unknown) {
    errorMessage.value =
      err instanceof FinoraApiError ? err.message : 'Unable to complete onboarding.';
  } finally {
    saving.value = false;
  }
}

onMounted(() => {
  void loadReferences();
});
</script>

<template>
  <div class="mx-auto flex min-h-screen max-w-3xl flex-col justify-center px-4 py-8">
    <div class="mb-6 flex flex-col items-center text-center">
      <FinBrandLogo
        variant="horizontal"
        size="sm"
        alt="Finora Personal Finance"
      />
      <h1 class="mt-3 text-xl font-bold text-[var(--fin-text-primary)]">
        Personalize Your Finora Workspace
      </h1>
      <p class="mt-1 text-xs text-[var(--fin-text-muted)]">
        Configure your currency, financial year, experience tier, and visual theme in under a minute.
      </p>
    </div>

    <nav
      aria-label="Onboarding progress"
      class="mb-5 grid grid-cols-2 gap-2 sm:grid-cols-4"
    >
      <div
        v-for="(step, idx) in STEPS"
        :key="step.key"
        :aria-current="idx === currentStepIndex ? 'step' : undefined"
        class="rounded-md border px-3 py-2 text-center text-xs font-medium transition-colors"
        :class="
          idx === currentStepIndex
            ? 'border-[var(--fin-transfer)] bg-[var(--fin-transfer)]/15 text-[var(--fin-text-primary)]'
            : idx < currentStepIndex
              ? 'border-[var(--fin-income)]/40 bg-[var(--fin-income)]/10 text-[var(--fin-income)]'
              : 'border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)] text-[var(--fin-text-muted)]'
        "
      >
        {{ step.label }}
      </div>
    </nav>

    <FinErrorBanner
      v-if="errorMessage"
      class="mb-4"
      title="Setup Error"
      :message="errorMessage"
      @retry="loadReferences"
    />

    <FinCard>
      <FinSkeleton
        v-if="loadingRefs"
        variant="text-line"
        :count="5"
      />

      <div
        v-else-if="currentStep === 'welcome_profile'"
        class="space-y-4"
      >
        <FinSelect
          :model-value="countryCode"
          label="Country / Region"
          placeholder="Select your country"
          :options="countryOptions"
          @update:model-value="handleCountryChange"
        />

        <FinSelect
          :model-value="baseCurrencyCode"
          label="Base Currency (ISO-4217)"
          :options="currencyOptions"
          required
          hint="All net worth & analytics reports aggregate into this currency."
          @update:model-value="handleCurrencyChange"
        />

        <FinSelect
          v-model="timezone"
          label="Timezone"
          :options="timezoneOptions"
          required
        />
      </div>

      <div
        v-else-if="currentStep === 'financial_year'"
        class="space-y-5"
      >
        <div class="space-y-2">
          <p class="text-xs font-medium uppercase tracking-wider text-[var(--fin-text-secondary)]">
            Financial Year Anchor
          </p>
          <div class="flex flex-wrap gap-2">
            <FinButton
              size="sm"
              :variant="fyMonth === 1 && fyDay === 1 ? 'primary' : 'secondary'"
              @click="applyFyPreset(1, 1)"
            >
              Jan 1 (Calendar)
            </FinButton>
            <FinButton
              size="sm"
              :variant="fyMonth === 4 && fyDay === 1 ? 'primary' : 'secondary'"
              @click="applyFyPreset(4, 1)"
            >
              Apr 1 (LK / IN / JP)
            </FinButton>
            <FinButton
              size="sm"
              :variant="fyMonth === 7 && fyDay === 1 ? 'primary' : 'secondary'"
              @click="applyFyPreset(7, 1)"
            >
              Jul 1 (AU / PK)
            </FinButton>
          </div>
        </div>

        <div class="space-y-2">
          <p class="text-xs font-medium uppercase tracking-wider text-[var(--fin-text-secondary)]">
            Experience Tier (Switchable Anytime — Never Alters Data)
          </p>
          <div class="grid gap-3 sm:grid-cols-3">
            <button
              v-for="tier in EXPERIENCE_TIERS"
              :key="tier.id"
              type="button"
              class="rounded-md border p-4 text-left transition-colors"
              :class="
                experienceMode === tier.id
                  ? 'border-[var(--fin-transfer)] bg-[var(--fin-transfer)]/15'
                  : 'border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)] hover:bg-[var(--fin-bg-card-hover)]'
              "
              @click="experienceMode = tier.id"
            >
              <p class="text-sm font-semibold text-[var(--fin-text-primary)]">
                {{ tier.title }}
              </p>
              <p class="mt-0.5 text-xs font-medium text-[var(--fin-transfer)]">
                {{ tier.tagline }}
              </p>
              <p class="mt-2 text-xs leading-relaxed text-[var(--fin-text-muted)]">
                {{ tier.details }}
              </p>
            </button>
          </div>
        </div>
      </div>

      <div
        v-else-if="currentStep === 'appearance'"
        class="space-y-5"
      >
        <div>
          <p class="mb-2 text-xs font-medium uppercase tracking-wider text-[var(--fin-text-secondary)]">
            Choose Your Visual Theme (Live Preview)
          </p>
          <div class="grid grid-cols-4 gap-2.5 sm:grid-cols-8">
            <button
              v-for="id in themeChoices"
              :key="id"
              type="button"
              :aria-label="`Preview ${id}`"
              :aria-pressed="themePreference === id"
              class="h-10 rounded-md border-2 transition-transform hover:scale-105"
              :class="[
                `bg-${id}`,
                themePreference === id
                  ? 'border-sky-400 ring-2 ring-sky-400/50'
                  : 'border-[var(--fin-border-strong)]',
              ]"
              @click="previewTheme(id)"
            />
          </div>
        </div>

        <FinCheckbox
          v-model="privacyBlurDefault"
          label="Enable Privacy Blur by default"
          description="Masks sensitive monetary figures until toggled in the top bar."
          variant="primary"
        />
      </div>

      <div
        v-else
        class="space-y-4"
      >
        <p class="text-sm text-[var(--fin-text-secondary)]">
          Review your initial setup. You can update every preference later in Profile &amp; Settings.
        </p>
        <dl class="grid gap-3 sm:grid-cols-2">
          <div class="rounded border border-[var(--fin-border-subtle)] p-3">
            <dt class="text-xs text-[var(--fin-text-muted)]">
              Base Currency &amp; Country
            </dt>
            <dd class="mt-1 flex items-center gap-2 text-sm font-semibold text-[var(--fin-text-primary)]">
              <FinBadge
                :label="baseCurrencyCode"
                tone="income"
              />
              <span>{{ countryCode || 'Global' }}</span>
            </dd>
          </div>
          <div class="rounded border border-[var(--fin-border-subtle)] p-3">
            <dt class="text-xs text-[var(--fin-text-muted)]">
              Experience Tier &amp; Theme
            </dt>
            <dd class="mt-1 flex items-center gap-2 text-sm font-semibold text-[var(--fin-text-primary)]">
              <FinBadge
                :label="experienceMode"
                tone="transfer"
              />
              <span>{{ themePreference }}</span>
            </dd>
          </div>
        </dl>
      </div>

      <template #footer>
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2">
            <FinButton
              v-if="currentStepIndex > 0"
              variant="secondary"
              size="sm"
              :disabled="saving"
              @click="currentStepIndex -= 1"
            >
              Back
            </FinButton>
            <FinButton
              v-if="currentStep !== 'ready' && baseCurrencyCode"
              variant="ghost"
              size="sm"
              :disabled="saving"
              @click="finishOnboarding(true)"
            >
              Skip for now
            </FinButton>
          </div>

          <FinButton
            v-if="currentStep !== 'ready'"
            variant="primary"
            :loading="saving"
            @click="saveCurrentStepAndAdvance"
          >
            Continue
          </FinButton>
          <FinButton
            v-else
            variant="primary"
            :loading="saving"
            @click="finishOnboarding(false)"
          >
            Complete Setup &amp; Enter Finora
          </FinButton>
        </div>
      </template>
    </FinCard>
  </div>
</template>
