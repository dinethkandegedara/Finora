<script setup lang="ts">
import {
  CategoryScale,
  Chart as ChartJS,
  Filler,
  LineElement,
  LinearScale,
  PointElement,
  Tooltip,
  type ChartData,
  type ChartOptions,
} from 'chart.js';
import { computed } from 'vue';
import { Line } from 'vue-chartjs';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import { useUiStore } from '@/stores/ui';

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Tooltip, Filler);

interface Props {
  labels: string[];
  values: string[];
  currencyCode: string;
  seriesLabel?: string;
  heightPx?: number;
}

const props = withDefaults(defineProps<Props>(), {
  seriesLabel: 'Balance',
  heightPx: 240,
});

const uiStore = useUiStore();

const chartData = computed<ChartData<'line'>>(() => ({
  labels: props.labels,
  datasets: [
    {
      label: props.seriesLabel,
      data: props.values.map((v) => {
        const n = Number.parseFloat(v);
        return Number.isFinite(n) ? n : 0;
      }),
      borderColor: '#38bdf8',
      backgroundColor: 'rgba(56, 189, 248, 0.14)',
      borderWidth: 2,
      pointRadius: props.labels.length > 40 ? 0 : 2.5,
      pointHoverRadius: 5,
      tension: 0.25,
      fill: true,
    },
  ],
}));

const chartOptions = computed<ChartOptions<'line'>>(() => ({
  responsive: true,
  maintainAspectRatio: false,
  interaction: {
    mode: 'index',
    intersect: false,
  },
  plugins: {
    legend: { display: false },
    tooltip: {
      callbacks: {
        label: (ctx) => {
          if (uiStore.privacyBlur) {
            return `${props.seriesLabel}: Balance hidden`;
          }
          const rawStr = props.values[ctx.dataIndex] ?? '0.00';
          return `${props.seriesLabel}: ${formatDecimalMoney(rawStr, { currencyCode: props.currencyCode })}`;
        },
      },
    },
  },
  scales: {
    x: {
      grid: { color: 'rgba(255, 255, 255, 0.06)' },
      ticks: { color: 'rgba(255, 255, 255, 0.65)', maxTicksLimit: 8 },
    },
    y: {
      grid: { color: 'rgba(255, 255, 255, 0.06)' },
      ticks: {
        color: 'rgba(255, 255, 255, 0.65)',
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
    :aria-label="uiStore.privacyBlur ? 'Balance chart hidden by privacy mode' : `${seriesLabel} history chart`"
  >
    <Line
      :data="chartData"
      :options="chartOptions"
    />
  </div>
</template>
