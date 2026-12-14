<script setup lang="ts">
import {
  ArcElement,
  Chart as ChartJS,
  Legend,
  Tooltip,
  type ChartData,
  type ChartOptions,
} from 'chart.js';
import { computed } from 'vue';
import { Doughnut } from 'vue-chartjs';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import { useUiStore } from '@/stores/ui';

ChartJS.register(ArcElement, Tooltip, Legend);

export interface DoughnutSlice {
  label: string;
  value: string;
  color?: string;
}

interface Props {
  slices: DoughnutSlice[];
  currencyCode: string;
  heightPx?: number;
  ariaLabel?: string;
}

const props = withDefaults(defineProps<Props>(), {
  heightPx: 240,
  ariaLabel: 'Distribution doughnut chart',
});

const uiStore = useUiStore();

const PALETTE = ['#38bdf8', '#34d399', '#a78bfa', '#fbbf24', '#fb7185', '#2dd4bf', '#94a3b8'];

// Top-6 + Other aggregation rule per docs/DESIGN_SYSTEM.md Part 7
const normalizedSlices = computed<DoughnutSlice[]>(() => {
  if (props.slices.length <= 6) {
    return props.slices;
  }
  const top6 = props.slices.slice(0, 6);
  const restSum = props.slices.slice(6).reduce((acc, s) => {
    const n = Number.parseFloat(s.value);
    return acc + (Number.isFinite(n) ? n : 0);
  }, 0);
  return [...top6, { label: 'Other', value: restSum.toFixed(4), color: '#94a3b8' }];
});

const chartData = computed<ChartData<'doughnut'>>(() => ({
  labels: normalizedSlices.value.map((s) => s.label),
  datasets: [
    {
      data: normalizedSlices.value.map((s) => {
        const n = Number.parseFloat(s.value);
        return Number.isFinite(n) ? n : 0;
      }),
      backgroundColor: normalizedSlices.value.map((s, i) => s.color ?? PALETTE[i % PALETTE.length]),
      borderWidth: 0,
    },
  ],
}));

const chartOptions = computed<ChartOptions<'doughnut'>>(() => ({
  responsive: true,
  maintainAspectRatio: false,
  cutout: '64%',
  plugins: {
    legend: {
      position: 'bottom',
      labels: { color: 'rgba(255, 255, 255, 0.78)', boxWidth: 12 },
    },
    tooltip: {
      callbacks: {
        label: (ctx) => {
          const slice = normalizedSlices.value[ctx.dataIndex];
          const label = slice?.label ?? '';
          if (uiStore.privacyBlur) {
            return `${label}: Hidden`;
          }
          return `${label}: ${formatDecimalMoney(slice?.value ?? '0.00', { currencyCode: props.currencyCode })}`;
        },
      },
    },
  },
}));
</script>

<template>
  <div
    :style="{ height: `${heightPx}px` }"
    class="relative w-full"
    :aria-label="uiStore.privacyBlur ? 'Chart hidden by privacy mode' : ariaLabel"
  >
    <Doughnut
      :data="chartData"
      :options="chartOptions"
    />
  </div>
</template>
