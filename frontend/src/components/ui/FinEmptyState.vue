<script setup lang="ts">
import { computed } from 'vue';

export type EmptyStateVariant = 'first-time' | 'filtered' | 'completed';

interface Props {
  variant?: EmptyStateVariant;
  title: string;
  description?: string;
  icon?: string;
}

const props = withDefaults(defineProps<Props>(), {
  variant: 'first-time',
  description: undefined,
  icon: undefined,
});

const resolvedIcon = computed<string>(() => {
  if (props.icon) {
    return props.icon;
  }
  switch (props.variant) {
    case 'filtered':
      return 'zmdi zmdi-search';
    case 'completed':
      return 'zmdi zmdi-check-circle';
    case 'first-time':
    default:
      return 'zmdi zmdi-inbox';
  }
});

const iconAccentClass = computed<string>(() => {
  switch (props.variant) {
    case 'completed':
      return 'text-[var(--fin-income)] bg-[var(--fin-income)]/15 border-[var(--fin-income)]/35';
    case 'filtered':
      return 'text-[var(--fin-transfer)] bg-[var(--fin-transfer)]/15 border-[var(--fin-transfer)]/35';
    case 'first-time':
    default:
      return 'text-[var(--fin-text-secondary)] bg-[var(--fin-bg-card-hover)] border-[var(--fin-border-strong)]';
  }
});
</script>

<template>
  <div
    class="flex flex-col items-center justify-center px-6 py-10 text-center"
    :data-empty-variant="variant"
  >
    <div
      class="mb-4 flex h-12 w-12 items-center justify-center rounded-full border text-xl"
      :class="iconAccentClass"
      aria-hidden="true"
    >
      <i :class="resolvedIcon" />
    </div>

    <h3 class="text-base font-semibold text-[var(--fin-text-primary)]">
      {{ title }}
    </h3>

    <p
      v-if="description"
      class="mt-1.5 max-w-md text-sm text-[var(--fin-text-muted)]"
    >
      {{ description }}
    </p>

    <div
      v-if="$slots.default"
      class="mt-3 text-xs text-[var(--fin-text-secondary)]"
    >
      <slot />
    </div>

    <div
      v-if="$slots.actions"
      class="mt-5 flex flex-wrap items-center justify-center gap-2.5"
    >
      <slot name="actions" />
    </div>
  </div>
</template>
