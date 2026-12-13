<script setup lang="ts">
import { computed, ref } from 'vue';
import FinInput from '@/components/ui/FinInput.vue';
import { FIN_ICON_CATALOG, isAllowedIconKey } from '@/utils/iconCatalog';

interface Props {
  modelValue: string;
  label?: string;
}

withDefaults(defineProps<Props>(), {
  label: 'Icon',
});

const emit = defineEmits<{
  (e: 'update:modelValue', value: string): void;
}>();

const search = ref<string>('');

const filteredIcons = computed(() => {
  const q = search.value.trim().toLowerCase();
  if (!q) return FIN_ICON_CATALOG;
  return FIN_ICON_CATALOG.filter(
    (entry) =>
      entry.label.toLowerCase().includes(q) ||
      entry.group.toLowerCase().includes(q) ||
      entry.key.toLowerCase().includes(q),
  );
});

function selectIcon(key: string): void {
  if (isAllowedIconKey(key)) {
    emit('update:modelValue', key);
  }
}
</script>

<template>
  <div class="space-y-2">
    <div class="flex items-center justify-between">
      <span class="text-xs font-medium text-[var(--fin-text-secondary)]">{{ label }}</span>
      <span class="text-xs text-[var(--fin-text-muted)]">{{ modelValue }}</span>
    </div>

    <FinInput
      v-model="search"
      placeholder="Search icons (e.g., car, gold, food)…"
    />

    <div
      class="grid max-h-40 grid-cols-6 gap-1.5 overflow-y-auto rounded-lg border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] p-2 sm:grid-cols-8"
      role="listbox"
      aria-label="Icon choices"
    >
      <button
        v-for="item in filteredIcons"
        :key="item.key"
        type="button"
        role="option"
        :aria-selected="modelValue === item.key"
        :title="`${item.label} (${item.group})`"
        class="flex h-9 w-full items-center justify-center rounded-md border text-base transition focus:outline-none focus:ring-2 focus:ring-sky-400"
        :class="
          modelValue === item.key
            ? 'border-sky-400 bg-sky-500/25 text-white'
            : 'border-transparent text-[var(--fin-text-secondary)] hover:bg-[var(--fin-bg-card-hover)] hover:text-white'
        "
        @click="selectIcon(item.key)"
      >
        <i
          :class="`zmdi ${item.key}`"
          aria-hidden="true"
        />
      </button>
    </div>
  </div>
</template>
