<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { FinButton, FinErrorBanner, FinInput } from '@/components/ui';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { FinoraApiError, type ValidationErrors } from '@/types/api';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const toastStore = useToastStore();

const token = ref<string>(typeof route.query.token === 'string' ? route.query.token : '');
const email = ref<string>(typeof route.query.email === 'string' ? route.query.email : '');
const password = ref<string>('');
const passwordConfirmation = ref<string>('');
const loading = ref<boolean>(false);
const formError = ref<string | null>(null);
const fieldErrors = ref<ValidationErrors>({});

async function handleSubmit(): Promise<void> {
  loading.value = true;
  formError.value = null;
  fieldErrors.value = {};

  try {
    const message = await authStore.resetPassword({
      token: token.value,
      email: email.value,
      password: password.value,
      password_confirmation: passwordConfirmation.value,
    });
    toastStore.success(message, 'Password Reset');
    await router.push('/login');
  } catch (err: unknown) {
    if (err instanceof FinoraApiError) {
      fieldErrors.value = err.validationErrors;
      formError.value = Object.keys(err.validationErrors).length === 0 ? err.message : null;
    } else {
      formError.value = 'Unable to reset password. Please request a new reset link.';
    }
  } finally {
    loading.value = false;
  }
}
</script>

<template>
  <AuthLayout
    title="Set New Password"
    subtitle="Choose a strong password for your Finora account"
  >
    <form
      class="space-y-4"
      novalidate
      @submit.prevent="handleSubmit"
    >
      <FinErrorBanner
        v-if="formError || fieldErrors.token?.[0]"
        title="Reset Failed"
        :message="formError ?? fieldErrors.token?.[0] ?? 'Invalid reset link.'"
        :retryable="false"
      />

      <FinInput
        v-model="email"
        label="Email Address"
        type="email"
        autocomplete="email"
        required
        :error="fieldErrors.email?.[0]"
      />

      <FinInput
        v-model="password"
        label="New Password"
        type="password"
        placeholder="Minimum 10 characters"
        autocomplete="new-password"
        required
        :error="fieldErrors.password?.[0]"
      />

      <FinInput
        v-model="passwordConfirmation"
        label="Confirm New Password"
        type="password"
        placeholder="Re-enter your new password"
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
        Update Password
      </FinButton>
    </form>

    <template #footer>
      <RouterLink
        to="/login"
        class="font-semibold text-[var(--fin-text-primary)] hover:underline"
      >
        Back to Sign In
      </RouterLink>
    </template>
  </AuthLayout>
</template>
