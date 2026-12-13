<script setup lang="ts">
import { computed, useId } from 'vue';

const ISO_DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

interface Props {
  /** Strictly YYYY-MM-DD date string (or empty string) — never a JS Date object. */
  modelValue: string;
  label?: string;
  min?: string;
  max?: string;
  error?: string;
  hint?: string;
  disabled?: boolean;
  required?: boolean;
  id?: string;
}

const props = withDefaults(defineProps<Props>(), {
  label: undefined,
  min: undefined,
  max: undefined,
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
const pickerId = computed<string>(() => props.id ?? generatedId);
const errorId = computed<string>(() => `${pickerId.value}-error`);
const hintId = computed<string>(() => `${pickerId.value}-hint`);

const describedBy = computed<string | undefined>(() => {
  const ids: string[] = [];
  if (props.error) ids.push(errorId.value);
  if (props.hint) ids.push(hintId.value);
  return ids.length > 0 ? ids.join(' ') : undefined;
});

const normalizedValue = computed<string>(() =>
  ISO_DATE_PATTERN.test(props.modelValue) ? props.modelValue : '',
);

function handleInput(event: Event): void {
  const target = event.target as HTMLInputElement;
  const raw = target.value.trim();

  if (raw === '' || ISO_DATE_PATTERN.test(raw)) {
    emit('update:modelValue', raw);
  }
}
</script>

<template>
  <div class="w-full space-y-1.5">
    <label
      v-if="label"
      :for="pickerId"
      class="block text-xs font-medium uppercase tracking-wider text-[var(--fin-text-secondary)]"
    >
      {{ label }}
      <span
        v-if="required"
        class="text-[var(--fin-danger)]"
        aria-hidden="true"
      >*</span>
    </label>

    <input
      :id="pickerId"
      type="date"
      :value="normalizedValue"
      :min="min"
      :max="max"
      :disabled="disabled"
      :required="required"
      :aria-invalid="error ? 'true' : undefined"
      :aria-describedby="describedBy"
      class="fin-tabular min-h-[40px] w-full rounded-[var(--fin-radius-input)] border bg-[var(--fin-bg-input)] px-3 py-2 text-sm text-[var(--fin-text-primary)] transition-colors disabled:cursor-not-allowed disabled:opacity-60"
      :class="error ? 'border-[var(--fin-danger)]' : 'border-[var(--fin-border-strong)]'"
      @input="handleInput"
    >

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
