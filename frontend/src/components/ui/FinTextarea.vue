<script setup lang="ts">
import { computed, useId } from 'vue';

interface Props {
  modelValue: string;
  label?: string;
  rows?: number;
  placeholder?: string;
  error?: string;
  hint?: string;
  disabled?: boolean;
  required?: boolean;
  maxlength?: number;
  id?: string;
}

const props = withDefaults(defineProps<Props>(), {
  label: undefined,
  rows: 3,
  placeholder: undefined,
  error: undefined,
  hint: undefined,
  disabled: false,
  required: false,
  maxlength: undefined,
  id: undefined,
});

const emit = defineEmits<{
  (e: 'update:modelValue', value: string): void;
  (e: 'blur', event: FocusEvent): void;
}>();

const generatedId = useId();
const textareaId = computed<string>(() => props.id ?? generatedId);
const errorId = computed<string>(() => `${textareaId.value}-error`);
const hintId = computed<string>(() => `${textareaId.value}-hint`);

const describedBy = computed<string | undefined>(() => {
  const ids: string[] = [];
  if (props.error) ids.push(errorId.value);
  if (props.hint) ids.push(hintId.value);
  return ids.length > 0 ? ids.join(' ') : undefined;
});

function handleInput(event: Event): void {
  const target = event.target as HTMLTextAreaElement;
  emit('update:modelValue', target.value);
}
</script>

<template>
  <div class="w-full space-y-1.5">
    <label
      v-if="label"
      :for="textareaId"
      class="block text-xs font-medium uppercase tracking-wider text-[var(--fin-text-secondary)]"
    >
      {{ label }}
      <span
        v-if="required"
        class="text-[var(--fin-danger)]"
        aria-hidden="true"
      >*</span>
    </label>

    <textarea
      :id="textareaId"
      :value="modelValue"
      :rows="rows"
      :placeholder="placeholder"
      :disabled="disabled"
      :required="required"
      :maxlength="maxlength"
      :aria-invalid="error ? 'true' : undefined"
      :aria-describedby="describedBy"
      class="min-h-[84px] w-full rounded-[var(--fin-radius-input)] border bg-[var(--fin-bg-input)] px-3 py-2 text-sm text-[var(--fin-text-primary)] placeholder:text-[var(--fin-text-muted)] transition-colors disabled:cursor-not-allowed disabled:opacity-60"
      :class="error ? 'border-[var(--fin-danger)]' : 'border-[var(--fin-border-strong)]'"
      @input="handleInput"
      @blur="emit('blur', $event)"
    />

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
