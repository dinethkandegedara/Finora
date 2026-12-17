<script setup lang="ts">
import { computed } from 'vue';

export type FormGridCols = 1 | 2 | 3 | 4;

interface Props {
  cols?: FormGridCols;
  compact?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
  cols: 2,
  compact: false,
});

const gridClass = computed<string>(() => {
  const gap = props.compact ? 'gap-3' : 'gap-x-4 gap-y-4';
  const colMap: Record<FormGridCols, string> = {
    1: 'grid-cols-1',
    2: 'grid-cols-1 sm:grid-cols-2',
    3: 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3',
    4: 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-4',
  };

  return `grid items-end ${gap} ${colMap[props.cols]}`;
});
</script>

<template>
  <div :class="gridClass">
    <slot />
  </div>
</template>
