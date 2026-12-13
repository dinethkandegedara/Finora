<script setup lang="ts">
import { computed, onMounted } from 'vue';
import FinSelect, { type SelectOption } from '@/components/ui/FinSelect.vue';
import { useReferenceStore } from '@/stores/reference';
import type { CurrencyReference } from '@/types/identity';

interface Props {
  modelValue: string;
  label?: string;
  currencies?: CurrencyReference[];
  error?: string;
  disabled?: boolean;
  required?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
  label: 'Currency',
  currencies: undefined,
  error: undefined,
  disabled: false,
  required: false,
});

const emit = defineEmits<{
  (e: 'update:modelValue', value: string): void;
}>();

const referenceStore = useReferenceStore();

const options = computed<SelectOption[]>(() => {
  const list = props.currencies ?? referenceStore.currencies;
  return list.map((c) => ({
    value: c.code,
    label: `${c.code} — ${c.name} (${c.symbol})`,
  }));
});

onMounted(() => {
  if (!props.currencies) {
    void referenceStore.ensureCurrencies();
  }
});
</script>

<template>
  <FinSelect
    :model-value="modelValue"
    :label="label"
    :options="options"
    :error="error"
    :disabled="disabled"
    :required="required"
    placeholder="Select currency"
    @update:model-value="emit('update:modelValue', $event)"
  />
</template>
