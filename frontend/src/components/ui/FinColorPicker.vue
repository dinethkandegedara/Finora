<script setup lang="ts">
import { FIN_COLOR_TOKENS } from '@/utils/iconCatalog';

interface Props {
  modelValue: string;
  label?: string;
}

withDefaults(defineProps<Props>(), {
  label: 'Color',
});

const emit = defineEmits<{
  (e: 'update:modelValue', value: string): void;
}>();
</script>

<template>
  <div class="space-y-2">
    <span class="block text-xs font-medium text-[var(--fin-text-secondary)]">{{ label }}</span>
    <div
      class="flex flex-wrap gap-2"
      role="radiogroup"
      :aria-label="label"
    >
      <button
        v-for="swatch in FIN_COLOR_TOKENS"
        :key="swatch.hex"
        type="button"
        role="radio"
        :aria-checked="modelValue.toLowerCase() === swatch.hex.toLowerCase()"
        :aria-label="swatch.name"
        :title="swatch.name"
        class="flex h-7 w-7 items-center justify-center rounded-full border-2 transition focus:outline-none focus:ring-2 focus:ring-white"
        :style="{ backgroundColor: swatch.hex }"
        :class="
          modelValue.toLowerCase() === swatch.hex.toLowerCase()
            ? 'scale-110 border-white shadow'
            : 'border-transparent opacity-85 hover:opacity-100'
        "
        @click="emit('update:modelValue', swatch.hex)"
      >
        <i
          v-if="modelValue.toLowerCase() === swatch.hex.toLowerCase()"
          class="zmdi zmdi-check text-xs text-white"
          aria-hidden="true"
        />
      </button>
    </div>
  </div>
</template>
