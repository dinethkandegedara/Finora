<script setup lang="ts">
export type SkeletonVariant = 'card' | 'metric-strip' | 'table-row' | 'text-line';

interface Props {
  variant?: SkeletonVariant;
  count?: number;
  columns?: number;
}

withDefaults(defineProps<Props>(), {
  variant: 'text-line',
  count: 3,
  columns: 4,
});
</script>

<template>
  <div
    aria-busy="true"
    aria-label="Loading content"
    role="status"
  >
    <div
      v-if="variant === 'metric-strip'"
      class="fin-card overflow-hidden"
    >
      <div class="fin-row-group divide-y divide-[var(--fin-border-subtle)] sm:divide-x sm:divide-y-0">
        <div
          v-for="idx in count"
          :key="idx"
          class="space-y-3 p-5"
        >
          <div class="h-6 w-2/3 animate-pulse rounded bg-[var(--fin-bg-card-hover)]" />
          <div class="h-1.5 w-full animate-pulse rounded bg-[var(--fin-bg-card-hover)]" />
          <div class="h-3.5 w-1/2 animate-pulse rounded bg-[var(--fin-bg-card-hover)]" />
        </div>
      </div>
    </div>

    <div
      v-else-if="variant === 'card'"
      class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
    >
      <div
        v-for="idx in count"
        :key="idx"
        class="fin-card space-y-3 p-5"
      >
        <div class="h-4 w-1/2 animate-pulse rounded bg-[var(--fin-bg-card-hover)]" />
        <div class="h-7 w-3/4 animate-pulse rounded bg-[var(--fin-bg-card-hover)]" />
        <div class="h-3 w-full animate-pulse rounded bg-[var(--fin-bg-card-hover)]" />
      </div>
    </div>

    <div
      v-else-if="variant === 'table-row'"
      class="divide-y divide-[var(--fin-border-subtle)]"
    >
      <div
        v-for="rowIdx in count"
        :key="rowIdx"
        class="grid gap-4 px-4 py-3.5"
        :style="{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }"
      >
        <div
          v-for="colIdx in columns"
          :key="colIdx"
          class="h-4 animate-pulse rounded bg-[var(--fin-bg-card-hover)]"
        />
      </div>
    </div>

    <div
      v-else
      class="space-y-2.5"
    >
      <div
        v-for="idx in count"
        :key="idx"
        class="h-4 animate-pulse rounded bg-[var(--fin-bg-card-hover)]"
        :class="idx === count ? 'w-2/3' : 'w-full'"
      />
    </div>
  </div>
</template>
