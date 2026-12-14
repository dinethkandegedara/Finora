<script setup lang="ts">
import {
  BarElement,
  CategoryScale,
  Chart as ChartJS,
  Legend,
  LinearScale,
  Tooltip,
  type ChartData,
  type ChartOptions,
} from 'chart.js';
import { computed } from 'vue';
import { Bar } from 'vue-chartjs';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import { useUiStore } from '@/stores/ui';

ChartJS.register(CategoryScale, LinearScale, BarElement, Tooltip, Legend);

export interface BarChartSeries {
  label: string;
  values: string[];
  color: string;
}

interface Props {
  labels: string[];
  series: BarChartSeries[];
  currencyCode: string;
  heightPx?: number;
  ariaLabel?: string;
}

const props = withDefaults(defineProps<Props>(), {
  heightPx: 260,
  ariaLabel: 'Financial bar chart',
});

const uiStore = useUiStore();

const chartData = computed<ChartData<'bar'>>(() => ({
  labels: props.labels,
  datasets: props.series.map((s) => ({
    label: s.label,
    data: s.values.map((v) => {
      const n = Number.parseFloat(v);
      return Number.isFinite(n) ? n : 0;
    }),
    backgroundColor: s.color,
    borderRadius: 4,
    maxBarThickness: 28,
  })),
}));

const chartOptions = computed<ChartOptions<'bar'>>(() => ({
  responsive: true,
  maintainAspectRatio: false,
  interaction: { mode: 'index', intersect: false },
  plugins: {
    legend: {
      display: props.series.length > 1,
      labels: { color: 'rgba(255, 255, 255, 0.78)', boxWidth: 12 },
    },
    tooltip: {
      callbacks: {
        label: (ctx) => {
          const ds = props.series[ctx.datasetIndex];
          const label = ds?.label ?? ctx.dataset.label ?? '';
          if (uiStore.privacyBlur) {
            return `${label}: Hidden`;
          }
          const rawStr = ds?.values[ctx.dataIndex] ?? '0.00';
          return `${label}: ${formatDecimalMoney(rawStr, { currencyCode: props.currencyCode })}`;
        },
      },
    },
  },
  scales: {
    x: {
      grid: { color: 'rgba(255, 255, 255, 0.06)' },
      ticks: { color: 'rgba(255, 255, 255, 0.68)' },
    },
    y: {
      grid: { color: 'rgba(255, 255, 255, 0.06)' },
      ticks: {
        color: 'rgba(255, 255, 255, 0.68)',
        callback: (val) => (uiStore.privacyBlur ? '••••' : String(val)),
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
    <Bar
      :data="chartData"
      :options="chartOptions"
    />
  </div>
</template>
