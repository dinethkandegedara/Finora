<script setup lang="ts">
import FinButton from './FinButton.vue';

interface Props {
  title?: string;
  message: string;
  requestId?: string | null;
  retryable?: boolean;
  retrying?: boolean;
}

withDefaults(defineProps<Props>(), {
  title: 'Something went wrong',
  requestId: null,
  retryable: true,
  retrying: false,
});

const emit = defineEmits<{
  (e: 'retry'): void;
}>();
</script>

<template>
  <div
    role="alert"
    class="fin-card flex flex-wrap items-start justify-between gap-4 border-[var(--fin-danger)]/50 bg-[var(--fin-danger)]/10 p-4"
  >
    <div class="flex min-w-0 items-start gap-3">
      <span
        class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[var(--fin-danger)]/20 text-base text-[var(--fin-danger)]"
        aria-hidden="true"
      >
        <i class="zmdi zmdi-alert-circle" />
      </span>
      <div class="min-w-0 space-y-1">
        <p class="text-sm font-semibold text-[var(--fin-text-primary)]">
          {{ title }}
        </p>
        <p class="text-sm text-[var(--fin-text-secondary)]">
          {{ message }}
        </p>
        <p
          v-if="requestId"
          class="fin-tabular text-[11px] text-[var(--fin-text-muted)]"
        >
          Reference ID: <code class="font-mono">{{ requestId }}</code>
        </p>
      </div>
    </div>

    <div
      v-if="retryable"
      class="shrink-0"
    >
      <FinButton
        variant="secondary"
        size="sm"
        :loading="retrying"
        @click="emit('retry')"
      >
        Retry
      </FinButton>
    </div>
  </div>
</template>
