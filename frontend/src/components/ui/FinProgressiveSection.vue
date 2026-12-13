<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';

export type DisclosureTier = 'beginner' | 'intermediate' | 'advanced';

interface Props {
  sectionKey: string;
  label: string;
  description?: string;
  minTier?: DisclosureTier;
  hasPopulatedData?: boolean;
  defaultExpanded?: boolean;
  rememberPreference?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
  description: undefined,
  minTier: 'intermediate',
  hasPopulatedData: false,
  defaultExpanded: false,
  rememberPreference: true,
});

const contentId = useId();

function storageKey(): string {
  return `finora:ui:section:${props.sectionKey}`;
}

function readPersistedState(): boolean | null {
  if (!props.rememberPreference || typeof window === 'undefined' || !window.localStorage) {
    return null;
  }
  try {
    const raw = window.localStorage.getItem(storageKey());
    if (raw === '1') return true;
    if (raw === '0') return false;
    return null;
  } catch {
    return null;
  }
}

function writePersistedState(value: boolean): void {
  if (!props.rememberPreference || typeof window === 'undefined' || !window.localStorage) {
    return;
  }
  try {
    window.localStorage.setItem(storageKey(), value ? '1' : '0');
  } catch {
    // Ignore storage quota or restricted-mode errors
  }
}

const initialExpanded = computed<boolean>(() => {
  if (props.hasPopulatedData) {
    return true;
  }
  const saved = readPersistedState();
  return saved !== null ? saved : props.defaultExpanded;
});

const isExpanded = ref<boolean>(initialExpanded.value);

// Mandatory Progressive Disclosure Rule: populated sections MUST auto-expand.
watch(
  () => props.hasPopulatedData,
  (populated) => {
    if (populated && !isExpanded.value) {
      isExpanded.value = true;
    }
  },
  { immediate: true },
);

function toggle(): void {
  isExpanded.value = !isExpanded.value;
  writePersistedState(isExpanded.value);
}
</script>

<template>
  <div class="rounded-md border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)]">
    <button
      type="button"
      class="flex min-h-[44px] w-full items-center justify-between gap-3 px-4 py-2.5 text-left transition-colors hover:bg-[var(--fin-bg-card-hover)]"
      :aria-expanded="isExpanded"
      :aria-controls="contentId"
      :data-tier="minTier"
      @click="toggle"
    >
      <div class="min-w-0">
        <span class="block text-sm font-medium text-[var(--fin-text-primary)]">
          {{ label }}
        </span>
        <span
          v-if="description"
          class="block text-xs text-[var(--fin-text-muted)]"
        >
          {{ description }}
        </span>
      </div>
      <div class="flex shrink-0 items-center gap-2">
        <span
          v-if="hasPopulatedData"
          class="rounded-full bg-[var(--fin-transfer)]/15 px-2 py-0.5 text-[11px] font-medium text-[var(--fin-transfer)]"
        >
          Configured
        </span>
        <i
          class="zmdi text-base text-[var(--fin-text-secondary)] transition-transform duration-150"
          :class="isExpanded ? 'zmdi-chevron-up' : 'zmdi-chevron-down'"
          aria-hidden="true"
        />
      </div>
    </button>

    <div
      v-show="isExpanded"
      :id="contentId"
      class="border-t border-[var(--fin-border-subtle)] p-4"
    >
      <slot />
    </div>
  </div>
</template>
