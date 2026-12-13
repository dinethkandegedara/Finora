<script setup lang="ts">
import { computed } from 'vue';

export type ButtonVariant = 'primary' | 'light' | 'secondary' | 'danger' | 'ghost';
export type ButtonSize = 'sm' | 'md' | 'lg';

interface Props {
  variant?: ButtonVariant;
  size?: ButtonSize;
  type?: 'button' | 'submit' | 'reset';
  loading?: boolean;
  disabled?: boolean;
  block?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
  variant: 'primary',
  size: 'md',
  type: 'button',
  loading: false,
  disabled: false,
  block: false,
});

const emit = defineEmits<{
  (e: 'click', event: MouseEvent): void;
}>();

const isDisabled = computed<boolean>(() => props.disabled || props.loading);

const variantClasses = computed<string>(() => {
  switch (props.variant) {
    case 'light':
      return 'border border-[var(--fin-border-strong)] bg-white/90 text-slate-900 hover:bg-white';
    case 'secondary':
      return 'border border-[var(--fin-border-strong)] bg-[var(--fin-bg-card-hover)] text-[var(--fin-text-primary)] hover:bg-white/15';
    case 'danger':
      return 'border border-red-400/50 bg-red-600/90 text-white hover:bg-red-600';
    case 'ghost':
      return 'border border-transparent bg-transparent text-[var(--fin-text-secondary)] hover:bg-[var(--fin-bg-card-hover)] hover:text-[var(--fin-text-primary)]';
    case 'primary':
    default:
      return 'border border-sky-400/50 bg-sky-600 text-white hover:bg-sky-500';
  }
});

const sizeClasses = computed<string>(() => {
  switch (props.size) {
    case 'sm':
      return 'min-h-[40px] px-3 py-1.5 text-xs';
    case 'lg':
      return 'min-h-[46px] px-5 py-2.5 text-base';
    case 'md':
    default:
      return 'min-h-[40px] px-4 py-2 text-sm';
  }
});

function handleClick(event: MouseEvent): void {
  if (isDisabled.value) {
    event.preventDefault();
    return;
  }
  emit('click', event);
}
</script>

<template>
  <button
    :type="type"
    :disabled="isDisabled"
    :aria-busy="loading ? 'true' : undefined"
    class="inline-flex items-center justify-center gap-2 rounded-md font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-55"
    :class="[variantClasses, sizeClasses, block ? 'w-full' : '']"
    @click="handleClick"
  >
    <span
      v-if="loading"
      class="inline-block h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent"
      aria-hidden="true"
    />
    <slot />
  </button>
</template>
