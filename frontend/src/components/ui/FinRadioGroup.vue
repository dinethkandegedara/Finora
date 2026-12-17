<script setup lang="ts">
import { useId } from 'vue';

export interface RadioOption {
  value: string;
  label: string;
  description?: string;
  disabled?: boolean;
}

interface Props {
  modelValue: string;
  options: RadioOption[];
  label?: string;
  direction?: 'vertical' | 'horizontal';
  name?: string;
}

const props = withDefaults(defineProps<Props>(), {
  label: undefined,
  direction: 'vertical',
  name: undefined,
});

const emit = defineEmits<{
  (e: 'update:modelValue', value: string): void;
}>();

const fallbackName = useId();
const groupName = props.name ?? fallbackName;
</script>

<template>
  <fieldset class="space-y-1.5">
    <legend
      v-if="label"
      class="text-xs font-medium uppercase tracking-wider text-[var(--fin-text-secondary)]"
    >
      {{ label }}
    </legend>
    <div
      class="flex gap-2.5"
      :class="direction === 'horizontal' ? 'flex-wrap items-center' : 'flex-col'"
    >
      <label
        v-for="opt in options"
        :key="opt.value"
        class="inline-flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-xs transition-colors"
        :class="[
          modelValue === opt.value
            ? 'border-[var(--fin-accent)] bg-[var(--fin-accent)]/15 text-[var(--fin-text-primary)]'
            : 'border-[var(--fin-border)] bg-[var(--fin-bg-input)] text-[var(--fin-text-secondary)] hover:text-[var(--fin-text-primary)]',
          opt.disabled ? 'cursor-not-allowed opacity-60' : '',
        ]"
      >
        <input
          type="radio"
          :name="groupName"
          :value="opt.value"
          :checked="modelValue === opt.value"
          :disabled="opt.disabled"
          class="accent-[var(--fin-accent)]"
          @change="emit('update:modelValue', opt.value)"
        >
        <span>
          <span class="block font-medium">{{ opt.label }}</span>
          <span
            v-if="opt.description"
            class="block text-[11px] text-[var(--fin-text-muted)]"
          >
            {{ opt.description }}
          </span>
        </span>
      </label>
    </div>
  </fieldset>
</template>
