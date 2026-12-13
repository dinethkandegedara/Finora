<script setup lang="ts">
import { computed } from 'vue';

export type BadgeTone =
  | 'neutral'
  | 'income'
  | 'expense'
  | 'transfer'
  | 'warning'
  | 'danger'
  | 'gold';

interface Props {
  label: string;
  tone?: BadgeTone;
  icon?: string;
}

const props = withDefaults(defineProps<Props>(), {
  tone: 'neutral',
  icon: undefined,
});

const toneClass = computed<string>(() => {
  switch (props.tone) {
    case 'income':
      return 'border-[var(--fin-income)]/40 bg-[var(--fin-income)]/15 text-[var(--fin-income)]';
    case 'expense':
      return 'border-[var(--fin-expense)]/40 bg-[var(--fin-expense)]/15 text-[var(--fin-expense)]';
    case 'transfer':
      return 'border-[var(--fin-transfer)]/40 bg-[var(--fin-transfer)]/15 text-[var(--fin-transfer)]';
    case 'warning':
      return 'border-[var(--fin-warning)]/40 bg-[var(--fin-warning)]/15 text-[var(--fin-warning)]';
    case 'danger':
      return 'border-[var(--fin-danger)]/40 bg-[var(--fin-danger)]/15 text-[var(--fin-danger)]';
    case 'gold':
      return 'border-[var(--fin-gold-accent)]/40 bg-[var(--fin-gold-accent)]/15 text-[var(--fin-gold-accent)]';
    case 'neutral':
    default:
      return 'border-[var(--fin-border-strong)] bg-[var(--fin-bg-card-hover)] text-[var(--fin-text-secondary)]';
  }
});
</script>

<template>
  <span
    class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium leading-5"
    :class="toneClass"
  >
    <i
      v-if="icon"
      :class="icon"
      aria-hidden="true"
    />
    <span>{{ label }}</span>
  </span>
</template>
