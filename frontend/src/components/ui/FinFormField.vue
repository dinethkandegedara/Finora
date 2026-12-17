<script setup lang="ts">
import FinInfoTip from './FinInfoTip.vue';

interface Props {
  label?: string;
  forId?: string;
  required?: boolean;
  hint?: string;
  error?: string;
  helpTitle?: string;
  helpText?: string;
  helpSlug?: string;
  layout?: 'vertical' | 'horizontal';
  colSpan?: 1 | 2 | 3 | 4;
}

const props = withDefaults(defineProps<Props>(), {
  label: undefined,
  forId: undefined,
  required: false,
  hint: undefined,
  error: undefined,
  helpTitle: undefined,
  helpText: undefined,
  helpSlug: undefined,
  layout: 'vertical',
  colSpan: 1,
});

const spanClass: Record<1 | 2 | 3 | 4, string> = {
  1: '',
  2: 'sm:col-span-2',
  3: 'sm:col-span-2 lg:col-span-3',
  4: 'sm:col-span-2 lg:col-span-4',
};
</script>

<template>
  <div
    class="w-full"
    :class="[
      spanClass[props.colSpan],
      layout === 'horizontal'
        ? 'flex flex-col gap-1.5 sm:flex-row sm:items-center sm:gap-4'
        : 'space-y-1.5',
    ]"
  >
    <div
      v-if="label || $slots.help"
      class="flex items-center gap-1.5"
      :class="layout === 'horizontal' ? 'sm:w-44 sm:shrink-0' : ''"
    >
      <label
        v-if="label"
        :for="forId"
        class="block text-xs font-medium uppercase leading-snug tracking-wider text-[var(--fin-text-secondary)]"
      >
        {{ label }}
        <span
          v-if="required"
          class="text-[var(--fin-danger)]"
          aria-hidden="true"
        >*</span>
      </label>
      <slot name="help">
        <FinInfoTip
          v-if="props.helpText"
          :title="props.helpTitle ?? props.label"
          :text="props.helpText"
          :help-slug="props.helpSlug"
        />
      </slot>
    </div>

    <div class="min-w-0 flex-1 space-y-1">
      <slot />

      <p
        v-if="error"
        role="alert"
        class="text-xs font-medium text-[var(--fin-danger)]"
      >
        {{ error }}
      </p>
      <p
        v-else-if="hint"
        class="text-xs text-[var(--fin-text-muted)]"
      >
        {{ hint }}
      </p>
    </div>
  </div>
</template>
