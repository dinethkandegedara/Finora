<script setup lang="ts">
import { useId } from 'vue';

interface Props {
  modelValue: boolean;
  label: string;
  description?: string;
  disabled?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
  description: undefined,
  disabled: false,
});

const emit = defineEmits<{
  (e: 'update:modelValue', value: boolean): void;
}>();

const toggleId = useId();

function toggle(): void {
  if (props.disabled) return;
  emit('update:modelValue', !props.modelValue);
}
</script>

<template>
  <div class="flex items-center justify-between gap-3 py-1">
    <div class="min-w-0">
      <label
        :for="toggleId"
        class="block cursor-pointer text-sm font-medium text-[var(--fin-text-primary)]"
        :class="disabled ? 'cursor-not-allowed opacity-60' : ''"
      >
        {{ label }}
      </label>
      <p
        v-if="description"
        class="text-xs text-[var(--fin-text-muted)]"
      >
        {{ description }}
      </p>
    </div>

    <button
      :id="toggleId"
      type="button"
      role="switch"
      :aria-checked="modelValue"
      :disabled="disabled"
      class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full border transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--fin-accent)]"
      :class="[
        modelValue
          ? 'border-[var(--fin-accent)] bg-[var(--fin-accent)]'
          : 'border-[var(--fin-border)] bg-[var(--fin-bg-input)]',
        disabled ? 'cursor-not-allowed opacity-60' : '',
      ]"
      @click="toggle"
    >
      <span
        class="inline-block h-4 w-4 rounded-full bg-white shadow transition-transform"
        :class="modelValue ? 'translate-x-5' : 'translate-x-1'"
      />
    </button>
  </div>
</template>
