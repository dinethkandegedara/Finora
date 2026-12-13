<script setup lang="ts">
import { computed, useId } from 'vue';

export interface SelectOption {
  value: string | number;
  label: string;
  disabled?: boolean;
}

interface Props {
  modelValue: string | number | null;
  options: SelectOption[];
  label?: string;
  placeholder?: string;
  error?: string;
  hint?: string;
  disabled?: boolean;
  required?: boolean;
  id?: string;
}

const props = withDefaults(defineProps<Props>(), {
  label: undefined,
  placeholder: undefined,
  error: undefined,
  hint: undefined,
  disabled: false,
  required: false,
  id: undefined,
});

const emit = defineEmits<{
  (e: 'update:modelValue', value: string): void;
}>();

const generatedId = useId();
const selectId = computed<string>(() => props.id ?? generatedId);
const errorId = computed<string>(() => `${selectId.value}-error`);
const hintId = computed<string>(() => `${selectId.value}-hint`);

const describedBy = computed<string | undefined>(() => {
  const ids: string[] = [];
  if (props.error) ids.push(errorId.value);
  if (props.hint) ids.push(hintId.value);
  return ids.length > 0 ? ids.join(' ') : undefined;
});

function handleChange(event: Event): void {
  const target = event.target as HTMLSelectElement;
  emit('update:modelValue', target.value);
}
</script>

<template>
  <div class="w-full space-y-1.5">
    <label
      v-if="label"
      :for="selectId"
      class="block text-xs font-medium uppercase tracking-wider text-[var(--fin-text-secondary)]"
    >
      {{ label }}
      <span
        v-if="required"
        class="text-[var(--fin-danger)]"
        aria-hidden="true"
      >*</span>
    </label>

    <select
      :id="selectId"
      :value="modelValue ?? ''"
      :disabled="disabled"
      :required="required"
      :aria-invalid="error ? 'true' : undefined"
      :aria-describedby="describedBy"
      class="min-h-[40px] w-full rounded-[var(--fin-radius-input)] border bg-[var(--fin-bg-input)] px-3 py-2 text-sm text-[var(--fin-text-primary)] transition-colors disabled:cursor-not-allowed disabled:opacity-60"
      :class="error ? 'border-[var(--fin-danger)]' : 'border-[var(--fin-border-strong)]'"
      @change="handleChange"
    >
      <option
        v-if="placeholder"
        value=""
        disabled
        class="bg-slate-900 text-slate-300"
      >
        {{ placeholder }}
      </option>
      <option
        v-for="option in options"
        :key="String(option.value)"
        :value="option.value"
        :disabled="option.disabled"
        class="bg-slate-900 text-white"
      >
        {{ option.label }}
      </option>
    </select>

    <p
      v-if="error"
      :id="errorId"
      role="alert"
      class="text-xs font-medium text-[var(--fin-danger)]"
    >
      {{ error }}
    </p>
    <p
      v-else-if="hint"
      :id="hintId"
      class="text-xs text-[var(--fin-text-muted)]"
    >
      {{ hint }}
    </p>
  </div>
</template>
