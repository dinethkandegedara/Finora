<script setup lang="ts">
import { computed, useId } from 'vue';
import { defaultDecimalDigitsFor, sanitizeMoneyInput } from '@/composables/useMoneyFormatter';
import type { DecimalString } from '@/types/money';

interface Props {
  modelValue: DecimalString;
  currencyCode?: string;
  decimalDigits?: number;
  label?: string;
  placeholder?: string;
  error?: string;
  hint?: string;
  disabled?: boolean;
  required?: boolean;
  allowNegative?: boolean;
  id?: string;
}

const props = withDefaults(defineProps<Props>(), {
  currencyCode: 'USD',
  decimalDigits: undefined,
  label: undefined,
  placeholder: '0.00',
  error: undefined,
  hint: undefined,
  disabled: false,
  required: false,
  allowNegative: false,
  id: undefined,
});

const emit = defineEmits<{
  (e: 'update:modelValue', value: DecimalString): void;
}>();

const generatedId = useId();
const inputId = computed<string>(() => props.id ?? generatedId);
const errorId = computed<string>(() => `${inputId.value}-error`);
const hintId = computed<string>(() => `${inputId.value}-hint`);

const resolvedDigits = computed<number>(
  () => props.decimalDigits ?? defaultDecimalDigitsFor(props.currencyCode),
);

const describedBy = computed<string | undefined>(() => {
  const ids: string[] = [];
  if (props.error) ids.push(errorId.value);
  if (props.hint) ids.push(hintId.value);
  return ids.length > 0 ? ids.join(' ') : undefined;
});

function handleKeydown(event: KeyboardEvent): void {
  if (event.key === 'e' || event.key === 'E' || event.key === '+') {
    event.preventDefault();
    return;
  }
  if (event.key === '.' && resolvedDigits.value === 0) {
    event.preventDefault();
    return;
  }
  if (event.key === '-' && !props.allowNegative) {
    event.preventDefault();
  }
}

function handleInput(event: Event): void {
  const target = event.target as HTMLInputElement;
  const sanitized = sanitizeMoneyInput(target.value, resolvedDigits.value, props.allowNegative);
  if (target.value !== sanitized) {
    target.value = sanitized;
  }
  emit('update:modelValue', sanitized);
}

function handlePaste(event: ClipboardEvent): void {
  const pasted = event.clipboardData?.getData('text') ?? '';
  if (!pasted) return;
  event.preventDefault();
  const sanitized = sanitizeMoneyInput(pasted, resolvedDigits.value, props.allowNegative);
  emit('update:modelValue', sanitized);
}
</script>

<template>
  <div class="w-full space-y-1.5">
    <label
      v-if="label"
      :for="inputId"
      class="block text-xs font-medium uppercase tracking-wider text-[var(--fin-text-secondary)]"
    >
      {{ label }}
      <span
        v-if="required"
        class="text-[var(--fin-danger)]"
        aria-hidden="true"
      >*</span>
    </label>

    <div
      class="flex min-h-[40px] items-center rounded-[var(--fin-radius-input)] border bg-[var(--fin-bg-input)] transition-colors"
      :class="
        error
          ? 'border-[var(--fin-danger)]'
          : 'border-[var(--fin-border-strong)] focus-within:border-[var(--fin-transfer)]'
      "
    >
      <span class="border-r border-[var(--fin-border-subtle)] px-3 text-xs font-semibold uppercase tracking-wider text-[var(--fin-text-secondary)]">
        {{ currencyCode }}
      </span>

      <input
        :id="inputId"
        type="text"
        inputmode="decimal"
        autocomplete="off"
        :value="modelValue"
        :placeholder="resolvedDigits === 0 ? '0' : placeholder"
        :disabled="disabled"
        :required="required"
        :aria-invalid="error ? 'true' : undefined"
        :aria-describedby="describedBy"
        class="fin-tabular min-h-[40px] w-full bg-transparent px-3 py-2 text-right text-sm font-medium text-[var(--fin-text-primary)] placeholder:text-[var(--fin-text-muted)] focus:outline-none disabled:cursor-not-allowed disabled:opacity-60"
        @keydown="handleKeydown"
        @input="handleInput"
        @paste="handlePaste"
        @wheel.prevent
      >
    </div>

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
