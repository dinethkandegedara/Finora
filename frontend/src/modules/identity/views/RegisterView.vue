<script setup lang="ts">
import { computed, ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { FinButton, FinErrorBanner, FinInput, FinProgressBar } from '@/components/ui';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { FinoraApiError, type ValidationErrors } from '@/types/api';

const router = useRouter();
const authStore = useAuthStore();

const name = ref<string>('');
const email = ref<string>('');
const password = ref<string>('');
const passwordConfirmation = ref<string>('');
const loading = ref<boolean>(false);
const formError = ref<string | null>(null);
const fieldErrors = ref<ValidationErrors>({});

const passwordStrength = computed<{ pct: number; label: string }>(() => {
  const val = password.value;
  if (!val) return { pct: 0, label: 'Use 10+ chars with uppercase, number & symbol' };

  let score = 0;
  if (val.length >= 10) score += 25;
  if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score += 25;
  if (/\d/.test(val)) score += 25;
  if (/[^A-Za-z0-9]/.test(val)) score += 25;

  const label =
    score <= 25 ? 'Weak' : score <= 50 ? 'Fair' : score <= 75 ? 'Good' : 'Strong';
  return { pct: score, label };
});

async function handleSubmit(): Promise<void> {
  loading.value = true;
  formError.value = null;
  fieldErrors.value = {};

  try {
    await authStore.register({
      name: name.value,
      email: email.value,
      password: password.value,
      password_confirmation: passwordConfirmation.value,
    });
    await router.push('/onboarding');
  } catch (err: unknown) {
    if (err instanceof FinoraApiError) {
      fieldErrors.value = err.validationErrors;
      formError.value = Object.keys(err.validationErrors).length === 0 ? err.message : null;
    } else {
      formError.value = 'Unable to create your account. Please try again.';
    }
  } finally {
    loading.value = false;
  }
}
</script>

<template>
  <AuthLayout
    title="Create Account"
    subtitle="Start organizing your entire financial life in Finora"
  >
    <form
      class="space-y-4"
      novalidate
      @submit.prevent="handleSubmit"
    >
      <FinErrorBanner
        v-if="formError"
        title="Registration Failed"
        :message="formError"
        :retryable="false"
      />

      <FinInput
        v-model="name"
        label="Full Name"
        placeholder="Enter your name"
        autocomplete="name"
        required
        :error="fieldErrors.name?.[0]"
      >
        <template #suffix>
          <i
            class="icon-user"
            aria-hidden="true"
          />
        </template>
      </FinInput>

      <FinInput
        v-model="email"
        label="Email Address"
        type="email"
        placeholder="you@example.com"
        autocomplete="email"
        required
        :error="fieldErrors.email?.[0]"
      >
        <template #suffix>
          <i
            class="icon-envelope"
            aria-hidden="true"
          />
        </template>
      </FinInput>

      <div class="space-y-2">
        <FinInput
          v-model="password"
          label="Password"
          type="password"
          placeholder="Minimum 10 characters"
          autocomplete="new-password"
          required
          :error="fieldErrors.password?.[0]"
        >
          <template #suffix>
            <i
              class="icon-lock"
              aria-hidden="true"
            />
          </template>
        </FinInput>

        <div class="space-y-1">
          <FinProgressBar
            :value-pct="passwordStrength.pct"
            :height-px="4"
            :show-overflow="false"
            label="Password strength"
          />
          <p class="text-[11px] text-[var(--fin-text-muted)]">
            Password strength: <strong class="text-[var(--fin-text-secondary)]">{{ passwordStrength.label }}</strong>
          </p>
        </div>
      </div>

      <FinInput
        v-model="passwordConfirmation"
        label="Confirm Password"
        type="password"
        placeholder="Re-enter your password"
        autocomplete="new-password"
        required
        :error="fieldErrors.password_confirmation?.[0]"
      />

      <FinButton
        type="submit"
        variant="light"
        block
        :loading="loading"
      >
        Sign Up
      </FinButton>
    </form>

    <template #footer>
      <span>Already have an account?</span>
      <RouterLink
        to="/login"
        class="ms-1 font-semibold text-[var(--fin-text-primary)] hover:underline"
      >
        Sign In here
      </RouterLink>
    </template>
  </AuthLayout>
</template>
