<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink } from 'vue-router';
import { FinButton, FinErrorBanner, FinInput } from '@/components/ui';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { FinoraApiError, type ValidationErrors } from '@/types/api';

const authStore = useAuthStore();

const email = ref<string>('');
const loading = ref<boolean>(false);
const successMessage = ref<string | null>(null);
const formError = ref<string | null>(null);
const fieldErrors = ref<ValidationErrors>({});

async function handleSubmit(): Promise<void> {
  loading.value = true;
  formError.value = null;
  fieldErrors.value = {};
  successMessage.value = null;

  try {
    successMessage.value = await authStore.forgotPassword(email.value);
  } catch (err: unknown) {
    if (err instanceof FinoraApiError) {
      fieldErrors.value = err.validationErrors;
      formError.value = Object.keys(err.validationErrors).length === 0 ? err.message : null;
    } else {
      formError.value = 'Unable to process request. Please try again.';
    }
  } finally {
    loading.value = false;
  }
}
</script>

<template>
  <AuthLayout
    title="Reset Password"
    subtitle="Enter your email address to receive a password reset link"
  >
    <div
      v-if="successMessage"
      role="status"
      class="rounded-md border border-[var(--fin-income)]/40 bg-[var(--fin-income)]/10 p-4 text-sm text-[var(--fin-text-primary)]"
    >
      {{ successMessage }}
    </div>

    <form
      v-else
      class="space-y-4"
      novalidate
      @submit.prevent="handleSubmit"
    >
      <FinErrorBanner
        v-if="formError"
        title="Request Failed"
        :message="formError"
        :retryable="false"
      />

      <FinInput
        v-model="email"
        label="Email Address"
        type="email"
        placeholder="you@example.com"
        autocomplete="email"
        required
        :error="fieldErrors.email?.[0]"
      />

      <FinButton
        type="submit"
        variant="light"
        block
        :loading="loading"
      >
        Send Reset Link
      </FinButton>
    </form>

    <template #footer>
      <span>Return to</span>
      <RouterLink
        to="/login"
        class="ms-1 font-semibold text-[var(--fin-text-primary)] hover:underline"
      >
        Sign In
      </RouterLink>
    </template>
  </AuthLayout>
</template>
