<script setup lang="ts">
import { computed } from 'vue';

interface Props {
  valuePct: number;
  heightPx?: number;
  showOverflow?: boolean;
  label?: string;
}

const props = withDefaults(defineProps<Props>(), {
  heightPx: 6,
  showOverflow: true,
  label: 'Progress',
});

const safeValue = computed<number>(() =>
  Number.isFinite(props.valuePct) ? Math.max(0, props.valuePct) : 0,
);

const clampedWidth = computed<number>(() => Math.min(100, safeValue.value));

const isOverflow = computed<boolean>(() => safeValue.value > 100);

const barColor = computed<string>(() => {
  if (safeValue.value >= 100) {
    return 'var(--fin-danger)';
  }
  if (safeValue.value >= 80) {
    return 'var(--fin-warning)';
  }
  return 'var(--fin-income)';
});

const overflowDelta = computed<string>(() => `+${Math.round(safeValue.value - 100)}% over`);
</script>

<template>
  <div class="w-full">
    <div
      class="w-full overflow-hidden rounded-full bg-[var(--fin-border-subtle)]"
      :style="{ height: `${heightPx}px` }"
      role="progressbar"
      :aria-label="label"
      :aria-valuenow="Math.round(safeValue)"
      aria-valuemin="0"
      aria-valuemax="100"
    >
      <div
        class="h-full rounded-full transition-[width] duration-300"
        :style="{ width: `${clampedWidth}%`, backgroundColor: barColor }"
      />
    </div>
    <p
      v-if="showOverflow && isOverflow"
      class="fin-tabular mt-1 text-right text-[11px] font-medium text-[var(--fin-danger)]"
    >
      {{ overflowDelta }}
    </p>
  </div>
</template>
