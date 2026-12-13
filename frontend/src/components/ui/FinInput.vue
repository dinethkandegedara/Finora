<script setup lang="ts">
import { computed, useId } from 'vue';

interface Props {
  modelValue: string | number;
  label?: string;
  type?: string;
  placeholder?: string;
  autocomplete?: string;
  error?: string;
  hint?: string;
  disabled?: boolean;
  required?: boolean;
  readonly?: boolean;
  id?: string;
  inputmode?: 'text' | 'decimal' | 'numeric' | 'email' | 'tel' | 'url' | 'search';
}

const props = withDefaults(defineProps<Props>(), {
  label: undefined,
  type: 'text',
  placeholder: undefined,
  autocomplete: undefined,
  error: undefined,
  hint: undefined,
  disabled: false,
  required: false,
  readonly: false,
  id: undefined,
  inputmode: undefined,
});

const emit = defineEmits<{
  (e: 'update:modelValue', value: string): void;
  (e: 'blur', event: FocusEvent): void;
  (e: 'focus', event: FocusEvent): void;
}>();

const generatedId = useId();
const inputId = computed<string>(() => props.id ?? generatedId);
const errorId = computed<string>(() => `${inputId.value}-error`);
const hintId = computed<string>(() => `${inputId.value}-hint`);

const describedBy = computed<string | undefined>(() => {
  const ids: string[] = [];
  if (props.error) {
    ids.push(errorId.value);
  }
  if (props.hint) {
    ids.push(hintId.value);
  }
  return ids.length > 0 ? ids.join(' ') : undefined;
});

function handleInput(event: Event): void {
  const target = event.target as HTMLInputElement;
  emit('update:modelValue', target.value);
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
      <span
        v-if="$slots.prefix"
        class="pl-3 text-sm text-[var(--fin-text-muted)]"
      >
        <slot name="prefix" />
      </span>

      <input
        :id="inputId"
        :type="type"
        :value="modelValue"
        :placeholder="placeholder"
        :autocomplete="autocomplete"
        :disabled="disabled"
        :required="required"
        :readonly="readonly"
        :inputmode="inputmode"
        :aria-invalid="error ? 'true' : undefined"
        :aria-describedby="describedBy"
        class="min-h-[40px] w-full bg-transparent px-3 py-2 text-sm text-[var(--fin-text-primary)] placeholder:text-[var(--fin-text-muted)] focus:outline-none disabled:cursor-not-allowed disabled:opacity-60"
        @input="handleInput"
        @blur="emit('blur', $event)"
        @focus="emit('focus', $event)"
      >

      <span
        v-if="$slots.suffix"
        class="pr-3 text-sm text-[var(--fin-text-muted)]"
      >
        <slot name="suffix" />
      </span>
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
