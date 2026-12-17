<script setup lang="ts">
import { ref, useId } from 'vue';
import FinButton from '@/components/ui/FinButton.vue';

export interface ActiveFilterChip {
  key: string;
  label: string;
}

interface Props {
  search?: string;
  searchPlaceholder?: string;
  activeCount?: number;
  chips?: ActiveFilterChip[];
  hasAdvanced?: boolean;
}

withDefaults(defineProps<Props>(), {
  search: '',
  searchPlaceholder: 'Search...',
  activeCount: 0,
  chips: () => [],
  hasAdvanced: true,
});

const emit = defineEmits<{
  (e: 'update:search', value: string): void;
  (e: 'submit'): void;
  (e: 'clear'): void;
  (e: 'removeChip', key: string): void;
}>();

const expanded = ref(false);
const panelId = useId();
</script>

<template>
  <div class="fin-glass rounded-xl border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)] p-3 shadow-[var(--fin-shadow-card)]">
    <div class="flex flex-wrap items-center gap-2">
      <div class="relative min-w-[200px] flex-1">
        <i
          class="zmdi zmdi-search pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-[var(--fin-text-muted)]"
          aria-hidden="true"
        />
        <input
          type="search"
          :value="search"
          :placeholder="searchPlaceholder"
          class="h-10 w-full rounded-[var(--fin-radius-input)] border border-[var(--fin-border)] bg-[var(--fin-bg-input)] pl-9 pr-3 text-xs text-[var(--fin-text-primary)] placeholder:text-[var(--fin-text-muted)] focus:border-[var(--fin-accent)] focus:outline-none"
          @input="emit('update:search', ($event.target as HTMLInputElement).value)"
          @keyup.enter="emit('submit')"
        >
      </div>

      <slot name="primary" />

      <FinButton
        v-if="hasAdvanced"
        type="button"
        variant="ghost"
        size="sm"
        :aria-expanded="expanded"
        :aria-controls="panelId"
        @click="expanded = !expanded"
      >
        <i
          class="zmdi zmdi-filter-list mr-1"
          aria-hidden="true"
        />
        Filters
        <span
          v-if="activeCount > 0"
          class="ml-1.5 inline-flex h-4 min-w-[16px] items-center justify-center rounded-full bg-[var(--fin-accent)] px-1 text-[10px] font-semibold text-white"
        >
          {{ activeCount }}
        </span>
      </FinButton>

      <FinButton
        type="button"
        variant="primary"
        size="sm"
        @click="emit('submit')"
      >
        Apply
      </FinButton>

      <button
        v-if="activeCount > 0 || search"
        type="button"
        class="text-xs text-[var(--fin-text-secondary)] underline hover:text-[var(--fin-text-primary)]"
        @click="emit('clear')"
      >
        Clear all
      </button>
    </div>

    <div
      v-if="chips.length > 0"
      class="mt-2.5 flex flex-wrap items-center gap-1.5"
    >
      <span
        v-for="chip in chips"
        :key="chip.key"
        class="inline-flex items-center gap-1 rounded-full border border-[var(--fin-border)] bg-[var(--fin-bg-input)] px-2.5 py-0.5 text-[11px] text-[var(--fin-text-primary)]"
      >
        <span>{{ chip.label }}</span>
        <button
          type="button"
          class="ml-0.5 text-[var(--fin-text-muted)] hover:text-[var(--fin-text-primary)]"
          :aria-label="`Remove ${chip.label}`"
          @click="emit('removeChip', chip.key)"
        >
          ×
        </button>
      </span>
    </div>

    <div
      v-if="hasAdvanced && expanded"
      :id="panelId"
      class="mt-3 border-t border-[var(--fin-border)] pt-3"
    >
      <slot name="advanced" />
    </div>
  </div>
</template>
