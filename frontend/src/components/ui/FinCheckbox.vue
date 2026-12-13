<script setup lang="ts">
import { computed, useId } from 'vue';

export type CheckboxVariant = 'white' | 'primary' | 'success';

interface Props {
  modelValue: boolean;
  label: string;
  description?: string;
  variant?: CheckboxVariant;
  error?: string;
  disabled?: boolean;
  id?: string;
}

const props = withDefaults(defineProps<Props>(), {
  description: undefined,
  variant: 'primary',
  error: undefined,
  disabled: false,
  id: undefined,
});

const emit = defineEmits<{
  (e: 'update:modelValue', value: boolean): void;
}>();

const generatedId = useId();
const checkboxId = computed<string>(() => props.id ?? generatedId);
const errorId = computed<string>(() => `${checkboxId.value}-error`);

const variantClass = computed<string>(() => `icheck-material-${props.variant}`);

function handleChange(event: Event): void {
  const target = event.target as HTMLInputElement;
  emit('update:modelValue', target.checked);
}
</script>

<template>
  <div class="space-y-1">
    <label
      :for="checkboxId"
      class="min-h-[40px] items-start py-1.5"
      :class="[variantClass, disabled ? 'cursor-not-allowed opacity-60' : '']"
    >
      <input
        :id="checkboxId"
        type="checkbox"
        :checked="modelValue"
        :disabled="disabled"
        :aria-invalid="error ? 'true' : undefined"
        :aria-describedby="error ? errorId : undefined"
        class="mt-0.5 shrink-0"
        @change="handleChange"
      >
      <span class="min-w-0">
        <span class="block text-sm text-[var(--fin-text-primary)]">{{ label }}</span>
        <span
          v-if="description"
          class="block text-xs text-[var(--fin-text-muted)]"
        >
          {{ description }}
        </span>
      </span>
    </label>

    <p
      v-if="error"
      :id="errorId"
      role="alert"
      class="text-xs font-medium text-[var(--fin-danger)]"
    >
      {{ error }}
    </p>
  </div>
</template>
