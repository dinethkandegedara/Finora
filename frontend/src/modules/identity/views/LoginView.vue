<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { FinButton, FinCheckbox, FinErrorBanner, FinInput } from '@/components/ui';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { FinoraApiError, type ValidationErrors } from '@/types/api';
import { sanitizeRedirectPath } from '@/utils/redirect';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();

const email = ref<string>('');
const password = ref<string>('');
const remember = ref<boolean>(false);
const loading = ref<boolean>(false);
const formError = ref<string | null>(null);
const fieldErrors = ref<ValidationErrors>({});

async function handleSubmit(): Promise<void> {
  loading.value = true;
  formError.value = null;
  fieldErrors.value = {};

  try {
    const user = await authStore.login({
      email: email.value,
      password: password.value,
      remember: remember.value,
    });

    if (!user.onboarding_progress?.is_completed) {
      await router.push('/onboarding');
      return;
    }

    const target = sanitizeRedirectPath(route.query.redirect, '/');
    await router.push(target);
  } catch (err: unknown) {
    if (err instanceof FinoraApiError) {
      fieldErrors.value = err.validationErrors;
      formError.value = Object.keys(err.validationErrors).length === 0 ? err.message : null;
    } else {
      formError.value = 'Unable to sign in. Please try again.';
    }
  } finally {
    loading.value = false;
  }
}
</script>

<template>
  <AuthLayout
    title="Sign In"
    subtitle="Access your Finora personal financial workspace"
  >
    <form
      class="space-y-4"
      novalidate
      @submit.prevent="handleSubmit"
    >
      <FinErrorBanner
        v-if="formError"
        title="Sign In Failed"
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
      >
        <template #suffix>
          <i
            class="icon-envelope"
            aria-hidden="true"
          />
        </template>
      </FinInput>

      <FinInput
        v-model="password"
        label="Password"
        type="password"
        placeholder="Enter your password"
        autocomplete="current-password"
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

      <div class="flex flex-wrap items-center justify-between gap-2">
        <FinCheckbox
          v-model="remember"
          label="Remember me"
          variant="white"
        />
        <RouterLink
          to="/forgot-password"
          class="text-xs font-medium text-[var(--fin-transfer)] hover:underline"
        >
          Reset Password?
        </RouterLink>
      </div>

      <FinButton
        type="submit"
        variant="light"
        block
        :loading="loading"
      >
        Sign In
      </FinButton>
    </form>

    <template #footer>
      <span>Do not have an account?</span>
      <RouterLink
        to="/register"
        class="ms-1 font-semibold text-[var(--fin-text-primary)] hover:underline"
      >
        Sign Up here
      </RouterLink>
    </template>
  </AuthLayout>
</template>
