<script setup lang="ts">
export interface TabItem {
  id: string;
  label: string;
  icon?: string;
  badge?: string | number;
  disabled?: boolean;
}

interface Props {
  modelValue: string;
  items: TabItem[];
  ariaLabel?: string;
}

const props = withDefaults(defineProps<Props>(), {
  ariaLabel: 'Section tabs',
});

const emit = defineEmits<{
  (e: 'update:modelValue', value: string): void;
}>();

function selectTab(item: TabItem): void {
  if (item.disabled || item.id === props.modelValue) {
    return;
  }
  emit('update:modelValue', item.id);
}

function handleKeydown(event: KeyboardEvent, currentIndex: number): void {
  const enabledItems = props.items
    .map((item, idx) => ({ item, idx }))
    .filter((entry) => !entry.item.disabled);

  if (enabledItems.length === 0) {
    return;
  }

  const currentPos = enabledItems.findIndex((entry) => entry.idx === currentIndex);
  if (currentPos === -1) {
    return;
  }

  let nextPos = currentPos;
  if (event.key === 'ArrowRight') {
    nextPos = (currentPos + 1) % enabledItems.length;
  } else if (event.key === 'ArrowLeft') {
    nextPos = (currentPos - 1 + enabledItems.length) % enabledItems.length;
  } else if (event.key === 'Home') {
    nextPos = 0;
  } else if (event.key === 'End') {
    nextPos = enabledItems.length - 1;
  } else {
    return;
  }

  event.preventDefault();
  const nextEntry = enabledItems[nextPos];
  if (nextEntry) {
    emit('update:modelValue', nextEntry.item.id);
  }
}
</script>

<template>
  <div
    role="tablist"
    :aria-label="ariaLabel"
    class="flex flex-wrap items-center gap-1 border-b border-[var(--fin-border-subtle)]"
  >
    <button
      v-for="(item, idx) in items"
      :key="item.id"
      type="button"
      role="tab"
      :aria-selected="modelValue === item.id"
      :disabled="item.disabled"
      :tabindex="modelValue === item.id ? 0 : -1"
      class="inline-flex min-h-[40px] items-center gap-2 border-b-2 px-4 py-2 text-sm font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-45"
      :class="
        modelValue === item.id
          ? 'border-[var(--fin-transfer)] text-[var(--fin-text-primary)]'
          : 'border-transparent text-[var(--fin-text-muted)] hover:text-[var(--fin-text-primary)]'
      "
      @click="selectTab(item)"
      @keydown="handleKeydown($event, idx)"
    >
      <i
        v-if="item.icon"
        :class="item.icon"
        aria-hidden="true"
      />
      <span>{{ item.label }}</span>
      <span
        v-if="item.badge !== undefined"
        class="fin-tabular rounded-full bg-[var(--fin-bg-card-hover)] px-1.5 py-0.5 text-[11px] text-[var(--fin-text-secondary)]"
      >
        {{ item.badge }}
      </span>
    </button>
  </div>
</template>
